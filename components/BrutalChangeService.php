<?php

namespace app\components;

use app\models\PriceHistoryCrypto;
use app\models\WalletCrypto;
use app\models\User;
use Yii;

/**
 * Service de détection et gestion des variations brutales de prix des cryptomonnaies
 *
 * Ce service analyse les variations de prix sur une période de 5 minutes et déclenche
 * des alertes personnalisées selon le profil de risque de chaque utilisateur.
 * Il gère également un système de cooldown pour éviter le spam d'alertes.
 *
 * Fonctionnalités principales :
 * - Détection des variations brutales (hausse/chute significative en 5 min)
 * - Alertes par email personnalisées selon le profil de risque
 * - Gestion des alertes urgentes en base de données
 * - Système de cooldown anti-spam
 * - Traitement optimisé par batch pour toutes les cryptos
 *
 * @package app\components
 * @author Votre nom
 * @since 1.0
 */
class BrutalChangeService
{
    /**
     * Cache des dernières alertes envoyées pour éviter le spam
     * Structure: [crypto_id => [risk_profile => timestamp]]
     *
     * @var array Cache mémoire des cooldowns par crypto et profil utilisateur
     */
    private static $lastAlerts = [];

    /**
     * Traite une cryptomonnaie complètement : détection brutal change + gestion alertes urgentes
     *
     * Cette méthode centrale évite la redondance de calcul en traitant d'un coup :
     * 1. Le calcul de variation de prix sur 5 minutes
     * 2. L'envoi d'alertes selon les profils utilisateurs
     * 3. La mise à jour des alertes urgentes en base
     * 4. La gestion des cooldowns anti-spam
     *
     * @param int $cryptoId ID de la cryptomonnaie à analyser
     * @param float $currentPrice Prix actuel en USD
     * @param int $currentTimestamp Timestamp Unix du prix actuel
     * @return void
     */
    private function processCryptoAlerts(int $cryptoId, float $currentPrice, int $currentTimestamp): void
    {
        // 1. Récupérer le prix d'il y a 5 minutes (300 secondes)
        $fiveMinutesAgo = $currentTimestamp - 300;
        $previousPrice = $this->getPriceAtTimestamp($cryptoId, $fiveMinutesAgo);

        if ($previousPrice === null) {
            Yii::info("Pas assez de données historiques pour crypto_id: {$cryptoId}");
            return;
        }

        // 2. Calculer la variation en pourcentage (UNE SEULE FOIS)
        $changePercent = (($currentPrice - $previousPrice) / $previousPrice) * 100;
        Yii::debug("Crypto {$cryptoId}: {$previousPrice} → {$currentPrice} = {$changePercent}%");

        // 3. Récupérer tous les wallets de cette crypto
        $walletsWithCrypto = WalletCrypto::find()
            ->with(['user', 'crypto'])
            ->where(['crypto_id' => $cryptoId])
            ->all();

        if (empty($walletsWithCrypto)) {
            return;
        }

        // 4. Traiter chaque wallet selon son profil
        $alertsSent = 0;
        $alertsCleared = 0;

        foreach ($walletsWithCrypto as $wallet) {
            $userRiskProfile = $wallet->user->risk_profile;
            $userThreshold = $this->getBrutalChangeThreshold($userRiskProfile);

            // Vérifier si la variation dépasse le seuil de l'utilisateur
            if (abs($changePercent) >= $userThreshold) {
                // BRUTAL CHANGE DÉTECTÉ pour ce profil
                if (!$this->isInCooldown($cryptoId, $userRiskProfile)) {
                    $this->sendBrutalChangeAlert($wallet, $changePercent, $previousPrice, $currentPrice);
                    $this->setCooldown($cryptoId, $userRiskProfile);
                    $alertsSent++;
                } else {
                    Yii::debug("Cooldown actif pour crypto {$cryptoId}, profil {$userRiskProfile}");
                }
            } else {
                // PAS DE BRUTAL CHANGE pour ce profil - effacer l'alerte urgente si elle existe
                if ($wallet->alert_urgent !== null) {
                    $wallet->alert_urgent = null;
                    $wallet->updated_at = date('Y-m-d H:i:s');

                    if ($wallet->save(false)) {
                        $alertsCleared++;
                        Yii::debug("Alerte urgente effacée pour wallet_id: {$wallet->id} (variation: {$changePercent}%, seuil: {$userThreshold}%)");
                    }
                }
            }
        }

        // 5. Logs de résumé
        if ($alertsSent > 0) {
            Yii::info("BrutalChange: {$alertsSent} alertes envoyées pour crypto_id: {$cryptoId}");
        }
        if ($alertsCleared > 0) {
            Yii::info("Alertes urgentes effacées: {$alertsCleared} wallets pour crypto_id: {$cryptoId}");
        }
    }

    /**
     * Point d'entrée principal : traite toutes les cryptos présentes dans les wallets
     *
     * Cette méthode optimise le traitement en ne vérifiant que les cryptomonnaies
     * qui sont effectivement détenues par des utilisateurs, évitant ainsi
     * des calculs inutiles sur des cryptos non suivies.
     *
     * À appeler après l'insertion en batch des nouveaux prix.
     *
     * @return void
     */
    public function checkAllBrutalChanges(): void
    {
        // Récupère seulement les cryptos qui sont dans des wallets
        $cryptosInWallets = (new \yii\db\Query())
            ->select(['crypto_id'])
            ->from('wallet_crypto')
            ->distinct()
            ->all();

        $cryptoIds = array_column($cryptosInWallets, 'crypto_id');

        if (empty($cryptoIds)) {
            Yii::info("Aucune crypto dans les wallets, pas de brutal change à vérifier");
            return;
        }

        // Récupère les prix les plus récents pour ces cryptos uniquement
        $latestPrices = $this->getLatestPricesForCryptos($cryptoIds);

        foreach ($latestPrices as $cryptoId => $priceData) {
            // Traiter cette crypto : brutal change + gestion des alertes urgentes
            $this->processCryptoAlerts($cryptoId, $priceData['price'], $priceData['timestamp']);
        }
    }

    /**
     * Récupère le prix historique le plus proche d'un timestamp donné
     *
     * Recherche dans l'historique des prix avec une tolérance de ±2.5 minutes
     * pour tenir compte des légers décalages dans la collecte des données.
     *
     * @param int $cryptoId ID de la cryptomonnaie
     * @param int $targetTimestamp Timestamp Unix cible (généralement il y a 5 minutes)
     * @return float|null Prix en USD ou null si aucune donnée trouvée
     */
    private function getPriceAtTimestamp(int $cryptoId, int $targetTimestamp): ?float
    {
        // Chercher le prix le plus proche (avant ou après) du timestamp cible
        $price = PriceHistoryCrypto::find()
            ->where(['cryptocurrency_id' => $cryptoId])
            ->andWhere(['<=', 'price_timestamp', $targetTimestamp + 150]) // tolérance de 2.5 min
            ->andWhere(['>=', 'price_timestamp', $targetTimestamp - 150])
            ->orderBy(['price_timestamp' => SORT_DESC])
            ->limit(1)
            ->one();

        return $price ? $price->price_usd : null;
    }

    /**
     * Récupère les prix les plus récents pour un ensemble de cryptomonnaies
     *
     * Utilise une sous-requête optimisée pour récupérer uniquement
     * le dernier prix de chaque crypto demandée.
     *
     * @param array $cryptoIds Liste des IDs de cryptomonnaies
     * @return array Tableau associatif [crypto_id => ['price' => float, 'timestamp' => int]]
     */
    private function getLatestPricesForCryptos(array $cryptoIds): array
    {
        $subquery = (new \yii\db\Query())
            ->select(['cryptocurrency_id', 'MAX(price_timestamp) AS max_ts'])
            ->from('price_history_crypto')
            ->where(['cryptocurrency_id' => $cryptoIds])
            ->groupBy('cryptocurrency_id');

        $latestPrices = PriceHistoryCrypto::find()
            ->alias('phc')
            ->innerJoin(['latest' => $subquery], 'phc.cryptocurrency_id = latest.cryptocurrency_id AND phc.price_timestamp = latest.max_ts')
            ->all();

        $result = [];
        foreach ($latestPrices as $price) {
            $result[$price->cryptocurrency_id] = [
                'price' => $price->price_usd,
                'timestamp' => $price->price_timestamp
            ];
        }

        return $result;
    }

    /**
     * Envoie une alerte de variation brutale par email et met à jour l'alerte urgente en base
     *
     * Cette méthode gère à la fois :
     * - L'envoi de l'email d'alerte personnalisé selon le profil utilisateur
     * - La mise à jour du champ alert_urgent (BUY/SELL) dans le wallet
     * - La personnalisation du message selon le type de variation (hausse/chute)
     *
     * @param WalletCrypto $wallet Wallet concerné par l'alerte
     * @param float $changePercent Pourcentage de variation (positif=hausse, négatif=chute)
     * @param float $previousPrice Prix précédent (il y a 5 minutes)
     * @param float $currentPrice Prix actuel
     * @return void
     */
    private function sendBrutalChangeAlert(WalletCrypto $wallet, float $changePercent, float $previousPrice, float $currentPrice): void
    {
        $crypto = $wallet->crypto;
        $user = $wallet->user;

        $direction = $changePercent > 0 ? 'HAUSSE' : 'CHUTE';
        $emoji = $changePercent > 0 ? '🚀' : '📉';
        $sign = $changePercent > 0 ? '+' : '';

        // NOUVEAU: Déterminer le type d'alerte urgente
        $alertType = $changePercent > 0 ? 'BUY' : 'SELL';

        $subject = sprintf(
            "%s ALERTE %s: %s%s%% en 5min",
            $emoji,
            $direction,
            $crypto->symbol,
            $sign . number_format($changePercent, 1)
        );

        $profileLabels = [1 => 'Défensif', 2 => 'Neutre', 3 => 'Agressif'];
        $profileLabel = $profileLabels[$user->risk_profile] ?? 'Inconnu';

        $body = sprintf(
            "Bonjour %s,\n\n" .
            "🚨 MOUVEMENT BRUTAL DÉTECTÉ:\n\n" .
            "💰 Crypto: %s (%s)\n" .
            "📊 Variation: %s%s%% en 5 minutes\n" .
            "💵 Prix: $%s → $%s\n" .
            "👤 Votre profil: %s (seuil: ±%s%%)\n" .
            "🏦 Votre position: %s %s sur %s\n\n" .
            "Cette alerte a été déclenchée car la variation dépasse votre seuil de tolérance.\n\n" .
            "---\n" .
            "Smart Portfolio Manager",
            $user->username,
            $crypto->name,
            $crypto->symbol,
            $sign,
            number_format($changePercent, 2),
            number_format($previousPrice, 2),
            number_format($currentPrice, 2),
            $profileLabel,
            $this->getBrutalChangeThreshold($user->risk_profile),
            number_format($wallet->amount, 6),
            $crypto->symbol,
            $wallet->exchange->name ?? 'Exchange inconnu'
        );

        try {
            // 1. Envoyer l'email
            Yii::$app->mailer->compose()
                ->setTo($user->email)
                ->setSubject($subject)
                ->setTextBody($body)
                ->send();

            // 2. NOUVEAU: Mettre à jour l'alerte urgente en base
            $wallet->alert_urgent = $alertType;
            $wallet->updated_at = date('Y-m-d H:i:s');

            // save(false) return true if save success
            if ($wallet->save(false)) {
                Yii::info("Alerte brutal change envoyée à {$user->email} pour {$crypto->symbol} - Alert urgent mis à jour: {$alertType}");
            } else {
                Yii::error("Erreur sauvegarde alert_urgent pour wallet_id: {$wallet->id}");
            }

        } catch (\Exception $e) {
            Yii::error("Erreur envoi email brutal change: " . $e->getMessage());
        }
    }

    /**
     * Efface manuellement les alertes urgentes pour une cryptomonnaie donnée
     *
     * Méthode utilitaire pour les cas particuliers, les tests ou la maintenance.
     * Remet à null le champ alert_urgent de tous les wallets concernés.
     *
     * @param int $cryptoId ID de la cryptomonnaie
     * @return void
     */
    public function clearUrgentAlerts(int $cryptoId): void
    {
        $walletsToUpdate = WalletCrypto::find()
            ->where(['crypto_id' => $cryptoId])
            ->andWhere(['NOT', ['alert_urgent' => null]])
            ->all();

        $cleared = 0;
        foreach ($walletsToUpdate as $wallet) {
            $wallet->alert_urgent = null;
            $wallet->updated_at = date('Y-m-d H:i:s');

            if ($wallet->save(false)) {
                $cleared++;
            }
        }

        if ($cleared > 0) {
            Yii::info("Alertes urgentes effacées manuellement: {$cleared} wallets pour crypto_id: {$cryptoId}");
        }
    }

    /**
     * Vérifie si une cryptomonnaie est en période de cooldown pour un profil donné
     *
     * Le système de cooldown évite le spam d'alertes en imposant un délai
     * minimum entre deux alertes pour la même crypto et le même profil utilisateur.
     *
     * @param int $cryptoId ID de la cryptomonnaie
     * @param int $riskProfile Profil de risque utilisateur (1=Défensif, 2=Neutre, 3=Agressif)
     * @return bool true si en cooldown, false si une nouvelle alerte peut être envoyée
     */
    private function isInCooldown(int $cryptoId, int $riskProfile): bool
    {
        if (!isset(self::$lastAlerts[$cryptoId][$riskProfile])) {
            return false;
        }

        $cooldownDuration = $this->getCooldownDuration();
        return (time() - self::$lastAlerts[$cryptoId][$riskProfile]) < $cooldownDuration;
    }

    /**
     * Définit le cooldown pour une cryptomonnaie et un profil donné
     *
     * Enregistre le timestamp actuel dans le cache pour empêcher
     * l'envoi d'alertes supplémentaires pendant la durée de cooldown.
     *
     * @param int $cryptoId ID de la cryptomonnaie
     * @param int $riskProfile Profil de risque utilisateur
     * @return void
     */
    private function setCooldown(int $cryptoId, int $riskProfile): void
    {
        if (!isset(self::$lastAlerts[$cryptoId])) {
            self::$lastAlerts[$cryptoId] = [];
        }
        self::$lastAlerts[$cryptoId][$riskProfile] = time();
    }

    /**
     * Retourne le seuil minimum de tous les profils de risque
     *
     * Utilisé pour optimiser les calculs en évitant de traiter
     * les variations trop faibles qui ne déclencheraient aucune alerte.
     *
     * @return float Seuil minimum en pourcentage
     */
    private function getMinThreshold(): float
    {
        $thresholds = Yii::$app->params['crypto_alerts']['brutalChange'] ?? [1 => 3.0, 2 => 5.0, 3 => 8.0];
        return min($thresholds);
    }

    /**
     * Récupère le seuil de variation brutale selon le profil de risque
     *
     * Les seuils sont configurés dans les paramètres de l'application :
     * - Profil 1 (Défensif) : seuil bas (ex: 3%)
     * - Profil 2 (Neutre) : seuil moyen (ex: 5%)
     * - Profil 3 (Agressif) : seuil haut (ex: 8%)
     *
     * @param int $riskProfile Profil de risque (1, 2 ou 3)
     * @return float Seuil en pourcentage
     */
    private function getBrutalChangeThreshold(int $riskProfile): float
    {
        return Yii::$app->params['crypto_alerts']['brutalChange'][$riskProfile] ?? 5.0;
    }

    /**
     * Récupère la durée de cooldown depuis la configuration
     *
     * @return int Durée en secondes (par défaut 3600s = 1 heure)
     */
    private function getCooldownDuration(): int
    {
        return Yii::$app->params['crypto_alerts']['cooldowns']['brutalChange'] ?? 3600;
    }

    /**
     * Remet à zéro le cache des cooldowns
     *
     * Utile principalement pour les tests unitaires ou pour forcer
     * la réinitialisation du système de cooldown.
     *
     * @return void
     */
    public static function resetCooldowns(): void
    {
        self::$lastAlerts = [];
    }
}
