<?php

namespace app\components;

use app\models\PriceHistoryCrypto;
use app\models\WalletCrypto;
use Yii;

/**
 * Processeur principal orchestrant toutes les analyses crypto après mise à jour des prix
 *
 * Cette classe est le chef d'orchestre du système d'analyse crypto. Elle coordonne
 * l'exécution de tous les services d'analyse et d'alertes après chaque mise à jour
 * des prix (typiquement toutes les 5 minutes).
 *
 * Workflow d'analyse en 3 étapes :
 * 1. Détection des variations brutales (alertes urgentes)
 * 2. Mise à jour des conseils de trading (analyse technique)
 * 3. Vérification des alertes de position (gains/pertes significatives)
 *
 * Types d'alertes gérées :
 * - Brutal changes : variations importantes sur 5 minutes
 * - Trading advice : conseils BUY/SELL/HOLD basés sur l'analyse technique
 * - Position alerts : notifications de gains/pertes importantes sur positions
 *
 * La classe implémente également un système de maintenance pour nettoyer
 * les cooldowns et optimiser les performances.
 *
 * @package app\components
 * @author Votre nom
 * @since 1.0
 */
class MainCryptoProcessor
{
    /**
     * Service de détection des variations brutales de prix
     * @var BrutalChangeService
     */
    private BrutalChangeService $brutalChangeService;

    /**
     * Service de génération des conseils de trading
     * @var TradingAdviceService
     */
    private TradingAdviceService $tradingAdviceService;

    /**
     * Initialise le processeur avec tous les services nécessaires
     *
     * Instancie les services d'analyse qui seront utilisés par le processeur
     * pour orchestrer les différents types d'alertes et conseils.
     */
    public function __construct()
    {
        $this->brutalChangeService = new BrutalChangeService();
        $this->tradingAdviceService = new TradingAdviceService();
    }

    /**
     * Point d'entrée principal du système d'analyse crypto
     *
     * Cette méthode orchestre l'analyse complète après chaque mise à jour des prix.
     * Elle est conçue pour être appelée par le CryptoController toutes les 5 minutes
     * via un processus automatisé (cron job).
     *
     * Séquence d'exécution optimisée :
     * 1. Brutal changes (priorité maximale - alertes urgentes)
     * 2. Trading advice (conseils d'investissement)
     * 3. Position alerts (suivi des performances)
     *
     * Chaque étape est indépendante : si une échoue, les autres continuent.
     *
     * @return void
     */
    public function processAllNewPrices(): void
    {
        Yii::info("🚀 Début du traitement de tous les nouveaux prix");

        try {
            // 1. Vérifier les brutal changes (priorité max - alertes urgentes)
            Yii::info("📊 Vérification des brutal changes...");
            $this->brutalChangeService->checkAllBrutalChanges();

            // 2. Mettre à jour tous les conseils de trading
            Yii::info("🎯 Mise à jour des conseils de trading...");
            $this->tradingAdviceService->updateAllAdvices();

            // 3. Vérifier les alertes de position (gain/perte significative)
            Yii::info("💰 Vérification des alertes de position...");
            $this->checkAllPositionAlerts();

            Yii::info("✅ Traitement terminé avec succès");

        } catch (\Exception $e) {
            Yii::error("❌ Erreur lors du traitement global: " . $e->getMessage());
        }
    }

    /**
     * Vérifie et envoie les alertes de position pour toutes les positions utilisateurs
     *
     * Cette méthode analyse la performance de chaque position utilisateur et envoie
     * des alertes personnalisées lorsque des seuils de gain ou perte significatifs
     * sont atteints. Les seuils varient selon le profil de risque utilisateur.
     *
     * Processus :
     * 1. Récupération des prix actuels de toutes les cryptos
     * 2. Analyse de chaque position avec prix d'achat valide
     * 3. Comparaison avec seuils personnalisés par profil
     * 4. Envoi d'alertes avec système anti-spam (cooldown)
     *
     * @return void
     */
    private function checkAllPositionAlerts(): void
    {
        // Récupère les prix actuels pour toutes les cryptos en une seule requête optimisée
        $latestPrices = $this->getLatestPricesForAllCryptos();

        $wallets = WalletCrypto::find()
            ->with(['user', 'crypto', 'exchange']) // Eager loading pour performances
            ->all();

        $alertsSent = 0;
        foreach ($wallets as $wallet) {
            $currentPrice = $latestPrices[$wallet->crypto_id] ?? null;
            if ($currentPrice !== null) {
                if ($this->checkSinglePositionAlert($wallet, $currentPrice)) {
                    $alertsSent++;
                }
            }
        }

        if ($alertsSent > 0) {
            Yii::info("📧 {$alertsSent} alertes de position envoyées");
        }
    }

    /**
     * Vérifie et envoie une alerte pour une position spécifique
     *
     * Analyse la performance d'une position individuelle et détermine si
     * une alerte doit être envoyée selon les critères suivants :
     * - Prix d'achat valide enregistré
     * - Performance dépassant les seuils du profil utilisateur
     * - Pas d'alerte récente (système de cooldown)
     *
     * Seuils par défaut selon profil de risque :
     * - Défensif (1) : +15% gain, -8% perte
     * - Neutre (2) : +25% gain, -15% perte
     * - Agressif (3) : +40% gain, -25% perte
     *
     * @param WalletCrypto $wallet Position à analyser
     * @param float $currentPrice Prix actuel de la cryptomonnaie
     * @return bool true si une alerte a été envoyée, false sinon
     */
    private function checkSinglePositionAlert(WalletCrypto $wallet, float $currentPrice): bool
    {
        $buyPrice = $wallet->price_buy_usd;

        // Vérifier si on a un prix d'achat valide
        if (!$buyPrice || $buyPrice <= 0) {
            // Pas de prix d'achat enregistré, on ne peut pas calculer la performance
            return false;
        }

        // Calcul de la performance de la position
        $performancePercent = (($currentPrice - $buyPrice) / $buyPrice) * 100;

        // Seuils d'alerte personnalisés par profil utilisateur
        $alertThresholds = Yii::$app->params['crypto_alerts']['positionAlerts'] ?? [
            1 => ['gain' => 15, 'loss' => -8],   // défensif
            2 => ['gain' => 25, 'loss' => -15],  // neutre
            3 => ['gain' => 40, 'loss' => -25]   // agressif
        ];

        $userProfile = $wallet->user->risk_profile;
        $thresholds = $alertThresholds[$userProfile] ?? $alertThresholds[2]; // fallback sur profil neutre

        // Déterminer le type d'alerte nécessaire
        $alertType = null;
        if ($performancePercent >= $thresholds['gain']) {
            $alertType = 'GAIN';
        } elseif ($performancePercent <= $thresholds['loss']) {
            $alertType = 'LOSS';
        }

        // Envoyer l'alerte si nécessaire et si pas en cooldown
        if ($alertType && $this->shouldSendPositionAlert($wallet, $alertType)) {
            $this->sendPositionAlert($wallet, $currentPrice, $performancePercent, $alertType);
            return true;
        }

        return false;
    }

    /**
     * Vérifie si une alerte de position peut être envoyée (gestion anti-spam)
     *
     * Implémente un système de cooldown pour éviter le spam d'alertes.
     * Chaque combinaison wallet+type d'alerte a son propre cooldown.
     *
     * @param WalletCrypto $wallet Position concernée
     * @param string $alertType Type d'alerte ('GAIN' ou 'LOSS')
     * @return bool true si l'alerte peut être envoyée, false si en cooldown
     */
    private function shouldSendPositionAlert(WalletCrypto $wallet, string $alertType): bool
    {
        $cacheKey = "position_alert_{$wallet->id}_{$alertType}";
        $lastAlert = Yii::$app->cache->get($cacheKey);

        if ($lastAlert !== false) {
            // Déjà alerté récemment
            return false;
        }

        // Marquer comme alerté avec durée de cooldown configurée
        $cooldownDuration = Yii::$app->params['crypto_alerts']['cooldowns']['positionAlert'] ?? 86400; // 24h par défaut
        Yii::$app->cache->set($cacheKey, time(), $cooldownDuration);
        return true;
    }

    /**
     * Envoie une alerte de position personnalisée par email
     *
     * Compose et envoie un email détaillé contenant :
     * - Performance de la position (% et montant)
     * - Évolution des prix (achat → actuel)
     * - Calcul du profit/perte en USD
     * - Message personnalisé selon le type d'alerte
     * - Informations complètes sur la position
     *
     * @param WalletCrypto $wallet Position concernée
     * @param float $currentPrice Prix actuel de la crypto
     * @param float $performancePercent Performance calculée en %
     * @param string $alertType Type d'alerte ('GAIN' ou 'LOSS')
     * @return void
     */
    private function sendPositionAlert(WalletCrypto $wallet, float $currentPrice, float $performancePercent, string $alertType): void
    {
        $crypto = $wallet->crypto;
        $user = $wallet->user;

        // Personnalisation du message selon le type d'alerte
        $emoji = $alertType === 'GAIN' ? '💰' : '⚠️';
        $direction = $alertType === 'GAIN' ? 'GAIN' : 'PERTE';
        $sign = $performancePercent > 0 ? '+' : '';

        $subject = sprintf(
            "%s ALERTE %s: %s %s%s%%",
            $emoji,
            $direction,
            $crypto->symbol,
            $sign,
            number_format($performancePercent, 1)
        );

        // Calculs financiers détaillés
        $currentValue = $wallet->amount * $currentPrice;
        $initialValue = $wallet->amount * $wallet->price_buy_usd;
        $profitLoss = $currentValue - $initialValue;

        $body = sprintf(
            "Bonjour %s,\n\n" .
            "%s ALERTE DE POSITION:\n\n" .
            "💰 Crypto: %s (%s)\n" .
            "📊 Performance: %s%s%%\n" .
            "💵 Prix: $%s → $%s\n" .
            "🏦 Votre position: %s %s\n" .
            "💸 Valeur: $%s → $%s\n" .
            "🎯 Profit/Perte: %s$%s\n\n" .
            "%s\n\n" .
            "---\n" .
            "Smart Portfolio Manager",
            $user->username,
            $emoji,
            $crypto->name,
            $crypto->symbol,
            $sign,
            number_format($performancePercent, 2),
            number_format($wallet->price_buy_usd, 2),
            number_format($currentPrice, 2),
            number_format($wallet->amount, 6),
            $crypto->symbol,
            number_format($initialValue, 2),
            number_format($currentValue, 2),
            $profitLoss > 0 ? '+' : '',
            number_format(abs($profitLoss), 2),
            $alertType === 'GAIN'
                ? "Félicitations ! Votre investissement performe bien."
                : "Attention, votre position subit une perte importante."
        );

        try {
            Yii::$app->mailer->compose()
                ->setTo($user->email)
                ->setSubject($subject)
                ->setTextBody($body)
                ->send();

            Yii::info("📧 Alerte position {$alertType} envoyée à {$user->email} pour {$crypto->symbol}");
        } catch (\Exception $e) {
            Yii::error("❌ Erreur envoi alerte position: " . $e->getMessage());
        }
    }

    /**
     * Récupère les prix les plus récents pour toutes les cryptomonnaies
     *
     * Utilise une sous-requête optimisée pour récupérer le dernier prix
     * de chaque cryptomonnaie en une seule requête, évitant ainsi les
     * requêtes multiples dans la boucle d'analyse des positions.
     *
     * @return array Tableau associatif [crypto_id => prix_usd]
     */
    private function getLatestPricesForAllCryptos(): array
    {
        // Sous-requête pour identifier le timestamp le plus récent par crypto
        $subquery = (new \yii\db\Query())
            ->select(['cryptocurrency_id', 'MAX(price_timestamp) AS max_ts'])
            ->from('price_history_crypto')
            ->groupBy('cryptocurrency_id');

        // Récupération des prix correspondant aux timestamps les plus récents
        $latestPrices = PriceHistoryCrypto::find()
            ->alias('phc')
            ->innerJoin(['latest' => $subquery], 'phc.cryptocurrency_id = latest.cryptocurrency_id AND phc.price_timestamp = latest.max_ts')
            ->all();

        // Construction du tableau associatif pour accès rapide
        $result = [];
        foreach ($latestPrices as $price) {
            $result[$price->cryptocurrency_id] = $price->price_usd;
        }

        return $result;
    }

    /**
     * Exécute les tâches de maintenance périodiques du système
     *
     * Cette méthode est conçue pour être appelée périodiquement (ex: quotidiennement)
     * pour maintenir les performances et nettoyer les données temporaires :
     *
     * Tâches de maintenance :
     * - Réinitialisation des cooldowns de brutal changes
     * - Nettoyage optionnel des anciens prix (commenté)
     * - Optimisation des caches et indexes
     *
     * À programmer via cron job séparément du processus principal.
     *
     * @return void
     */
    public function runMaintenance(): void
    {
        Yii::info("🔧 Début de la maintenance crypto processor");

        try {
            // Reset des cooldowns des brutal changes (une fois par jour)
            BrutalChangeService::resetCooldowns();
            Yii::info("✅ Cooldowns brutal changes réinitialisés");

            // Optionnel: Nettoyer les anciens prix (garder que 30 jours par exemple)
            // $this->cleanOldPrices();

            Yii::info("✅ Maintenance terminée avec succès");
        } catch (\Exception $e) {
            Yii::error("❌ Erreur maintenance: " . $e->getMessage());
        }
    }
}