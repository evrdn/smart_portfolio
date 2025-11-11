<?php

namespace app\components;

use app\models\PriceHistoryCrypto;
use app\models\WalletCrypto;
use app\models\User;
use Yii;

/**
 * Service d'analyse technique et génération de conseils de trading automatisés
 *
 * Ce service implémente un système d'analyse technique sophistiqué pour générer
 * des conseils de trading (BUY/SELL/HOLD) personnalisés selon le profil de risque
 * de chaque utilisateur. Il combine plusieurs indicateurs techniques :
 *
 * Indicateurs utilisés :
 * - Moyennes mobiles (court, moyen, long terme)
 * - Variations temporelles (1h, 4h, 24h, 7j)
 * - Performance des positions individuelles
 * - Volatilité récente (écart-type)
 * - Indice Fear & Greed du marché
 *
 * Système de notation :
 * - Calcul de scores BUY et SELL basés sur les signaux techniques
 * - Seuils configurables selon le profil de risque utilisateur
 * - Priorité à la protection du capital (SELL prioritaire sur BUY)
 * - Paramètres take-profit et stop-loss personnalisés
 *
 * @package app\components
 * @author Votre nom
 * @since 1.0
 */
class TradingAdviceService
{

    /**
     * Génère un conseil de trading personnalisé pour une position spécifique
     *
     * Cette méthode centrale analyse une position utilisateur en :
     * 1. Récupérant l'historique de prix nécessaire aux calculs
     * 2. Calculant tous les indicateurs techniques
     * 3. Évaluant les scores BUY et SELL selon le profil utilisateur
     * 4. Prenant une décision finale (BUY/SELL/HOLD)
     *
     * Le conseil tient compte du profil de risque utilisateur pour adapter
     * les seuils de décision et les niveaux de take-profit/stop-loss.
     *
     * @param WalletCrypto $wallet Position utilisateur à analyser
     * @return string Conseil généré : 'BUY', 'SELL' ou 'HOLD'
     */
    public function generateAdviceForWallet(WalletCrypto $wallet): string
    {
        $cryptoId = $wallet->crypto_id;
        $userProfile = $wallet->user->risk_profile;

        // Récupérer l'historique nécessaire (24h + marge)
        $priceHistory = $this->getPriceHistory($cryptoId, $this->getMALong() /* + 50*/); // remettre le +50 quand on aura assez de données

        if (count($priceHistory) < $this->getMALong()) {
            Yii::warning("Pas assez de données pour crypto_id: {$cryptoId}");
            return 'HOLD'; // Par défaut si pas assez de données
        }

        // Calculer tous les indicateurs techniques en une fois
        $indicators = $this->calculateIndicators($priceHistory, $wallet);

        // Calculer les scores BUY et SELL selon le profil utilisateur
        $buyScore = $this->calculateBuyScore($indicators, $userProfile);
        $sellScore = $this->calculateSellScore($indicators, $userProfile);

        // Décision finale avec priorité à la protection du capital
        $advice = $this->makeDecision($buyScore, $sellScore, $userProfile);

        Yii::debug([
            'crypto_id' => $cryptoId,
            'user_profile' => $userProfile,
            'indicators' => $indicators,
            'buy_score' => $buyScore,
            'sell_score' => $sellScore,
            'advice' => $advice
        ], __METHOD__);

        return $advice;
    }

    /**
     * Met à jour les conseils de trading pour tous les wallets utilisateurs
     *
     * Processus de mise à jour globale qui :
     * - Récupère tous les wallets avec leurs relations (user, crypto)
     * - Génère un nouveau conseil pour chaque position
     * - Met à jour uniquement les conseils qui ont changé
     * - Comptabilise et log le nombre de mises à jour effectuées
     *
     * Cette méthode est conçue pour être appelée périodiquement (ex: toutes les heures)
     * par un processus automatisé (cron job).
     *
     * @return void
     */
    public function updateAllAdvices(): void
    {
        $wallets = WalletCrypto::find()
            ->with(['user', 'crypto']) // Eager loading pour optimiser les performances
            ->all();

        $updated = 0;
        foreach ($wallets as $wallet) {
            $newAdvice = $this->generateAdviceForWallet($wallet);

            // Mise à jour seulement si le conseil a changé
            if ($wallet->advice !== $newAdvice) {
                $wallet->advice = $newAdvice;
                $wallet->updated_at = date('Y-m-d H:i:s');

                if ($wallet->save(false)) {
                    $updated++;
                } else {
                    Yii::error("Erreur sauvegarde advice pour wallet_id: {$wallet->id}");
                }
            }
        }

        Yii::info("Conseils mis à jour: {$updated} wallets modifiés");
    }

    /**
     * Récupère l'historique des prix pour une cryptomonnaie donnée
     *
     * Récupère les N derniers points de prix dans l'ordre chronologique
     * (du plus ancien au plus récent) pour faciliter les calculs d'indicateurs.
     *
     * @param int $cryptoId ID de la cryptomonnaie
     * @param int $limit Nombre de points de prix à récupérer
     * @return array Tableau de PriceHistoryCrypto dans l'ordre chronologique
     */
    private function getPriceHistory(int $cryptoId, int $limit): array
    {
        $prices = PriceHistoryCrypto::find()
            ->where(['cryptocurrency_id' => $cryptoId])
            ->orderBy(['price_timestamp' => SORT_DESC])
            ->limit($limit)
            ->all();

        // Retourner dans l'ordre chronologique (plus ancien en premier)
        return array_reverse($prices);
    }

    /**
     * Calcule tous les indicateurs techniques nécessaires à l'analyse
     *
     * Cette méthode centralise le calcul de tous les indicateurs utilisés
     * pour la prise de décision de trading :
     *
     * Indicateurs calculés :
     * - Moyennes mobiles (court/moyen/long terme)
     * - Variations temporelles sur différentes périodes
     * - Performance de la position actuelle
     * - Volatilité récente (risque)
     * - Sentiment de marché (Fear & Greed)
     *
     * @param array $priceHistory Historique des prix dans l'ordre chronologique
     * @param WalletCrypto $wallet Position utilisateur pour calcul de performance
     * @return array Tableau associatif contenant tous les indicateurs calculés
     */
    private function calculateIndicators(array $priceHistory, WalletCrypto $wallet): array
    {
        $prices = array_map(fn($p) => $p->price_usd, $priceHistory);
        $currentPrice = end($prices);
        $currentTimestamp = end($priceHistory)->price_timestamp;

        return [
            // Moyennes mobiles pour déterminer les tendances
            'ma_short' => $this->calculateMA($prices, $this->getMAShort()),
            'ma_medium' => $this->calculateMA($prices, $this->getMAMedium()),
            'ma_long' => $this->calculateMA($prices, $this->getMALong()),

            // Prix de référence actuel
            'current_price' => $currentPrice,

            // Variations temporelles pour analyser le momentum
            'change_1h' => $this->calculatePeriodChange($priceHistory, $currentTimestamp, $this->getPeriod1H()),
            'change_4h' => $this->calculatePeriodChange($priceHistory, $currentTimestamp, $this->getPeriod4H()),
            'change_24h' => $this->calculatePeriodChange($priceHistory, $currentTimestamp, $this->getPeriod24H()),
            'change_7d' => $this->calculatePeriodChange($priceHistory, $currentTimestamp, $this->getPeriod7D()),

            // Performance de la position utilisateur (avec protection division par zéro)
            'performance_percent' => ($wallet->price_buy_usd > 0)
                ? (($currentPrice - $wallet->price_buy_usd) / $wallet->price_buy_usd) * 100
                : 0,

            // Mesure de risque : volatilité récente (écart-type sur période)
            'volatility_24h' => $this->calculateVolatility($prices, $this->getMALong()),

            // Sentiment de marché global
            'fear_greed' => $this->getFearAndGreedFromCache()
        ];
    }

    /**
     * Calcule une moyenne mobile sur une période donnée
     *
     * La moyenne mobile lisse les fluctuations de prix pour identifier
     * les tendances de fond. Utilisée pour détecter les signaux d'achat/vente.
     *
     * @param array $prices Tableau des prix
     * @param int $period Nombre de périodes pour le calcul
     * @return float|null Moyenne mobile ou null si pas assez de données
     */
    private function calculateMA(array $prices, int $period): ?float
    {
        if (count($prices) < $period) {
            return null;
        }

        $slice = array_slice($prices, -$period);
        return array_sum($slice) / count($slice);
    }

    /**
     * Calcule la variation de prix sur une période temporelle donnée
     *
     * Compare le prix actuel avec le prix le plus proche du timestamp cible
     * pour mesurer le momentum sur différentes échelles de temps.
     *
     * @param array $priceHistory Historique complet des prix
     * @param int $currentTimestamp Timestamp du prix actuel
     * @param int $periodSeconds Période en secondes à analyser
     * @return float|null Variation en pourcentage ou null si données insuffisantes
     */
    private function calculatePeriodChange(array $priceHistory, int $currentTimestamp, int $periodSeconds): ?float
    {
        $targetTimestamp = $currentTimestamp - $periodSeconds;
        $currentPrice = end($priceHistory)->price_usd;

        // Trouver le prix le plus proche du timestamp cible (tolérance aux gaps de données)
        $pastPrice = null;
        $minDiff = PHP_INT_MAX;

        foreach ($priceHistory as $price) {
            $diff = abs($price->price_timestamp - $targetTimestamp);
            if ($diff < $minDiff) {
                $minDiff = $diff;
                $pastPrice = $price->price_usd;
            }
        }

        if ($pastPrice === null) {
            return null;
        }

        return (($currentPrice - $pastPrice) / $pastPrice) * 100;
    }

    /**
     * Calcule la volatilité récente (mesure de risque)
     *
     * Utilise l'écart-type des prix pour mesurer l'instabilité récente.
     * Une volatilité élevée indique un risque accru.
     *
     * @param array $prices Tableau des prix
     * @param int $period Période pour le calcul de l'écart-type
     * @return float|null Écart-type des prix ou null si données insuffisantes
     */
    private function calculateVolatility(array $prices, int $period): ?float
    {
        if (count($prices) < $period) {
            return null;
        }

        $slice = array_slice($prices, -$period);
        $mean = array_sum($slice) / count($slice);

        $squaredDiffs = array_map(fn($price) => pow($price - $mean, 2), $slice);
        $variance = array_sum($squaredDiffs) / count($squaredDiffs);

        return sqrt($variance);
    }

    /**
     * Calcule le score d'achat basé sur les signaux techniques positifs
     *
     * Évalue 6 signaux techniques pour déterminer la force du signal d'achat :
     * 1. Tendance haussière des moyennes mobiles
     * 2. Momentum positif à court terme
     * 3. Gains modérés récents (pas de sur-achat)
     * 4. Fear & Greed raisonnable (pas d'euphorie)
     * 5. Prix au-dessus de la tendance long terme
     * 6. Faible volatilité (stabilité)
     *
     * @param array $indicators Tous les indicateurs techniques calculés
     * @param int $userProfile Profil de risque utilisateur (non utilisé actuellement)
     * @return int Score d'achat (0-6)
     */
    private function calculateBuyScore(array $indicators, int $userProfile): int
    {
        $score = 0;

        // Signal 1: Tendance haussière des moyennes mobiles (alignement bullish)
        if ($indicators['current_price'] > $indicators['ma_short'] &&
            $indicators['ma_short'] > $indicators['ma_medium']) {
            $score++;
        }

        // Signal 2: Momentum positif à court terme (1h et 4h en hausse)
        if ($indicators['change_1h'] > 0 && $indicators['change_4h'] > 0) {
            $score++;
        }

        // Signal 3: Pas de sur-achat (variation 24h dans une fourchette raisonnable)
        if ($indicators['change_24h'] >= $this->getSignalConfig('moderateGainMin') &&
            $indicators['change_24h'] <= $this->getSignalConfig('moderateGainMax')) {
            $score++;
        }

        // Signal 4: Fear & Greed pas trop élevé (éviter l'euphorie de marché)
        if ($indicators['fear_greed'] !== null &&
            $indicators['fear_greed'] < $this->getSignalConfig('fearGreedBuyMax')) {
            $score++;
        }

        // Signal 5: Prix au-dessus de la moyenne long terme (tendance générale positive)
        if ($indicators['current_price'] > $indicators['ma_long']) {
            $score++;
        }

        // Signal 6: Faible volatilité récente (stabilité = moins de risque)
        if ($indicators['volatility_24h'] !== null) {
            $avgPrice = $indicators['current_price'];
            $volatilityPercent = ($indicators['volatility_24h'] / $avgPrice) * 100;
            if ($volatilityPercent < $this->getSignalConfig('volatilityThreshold')) {
                $score++;
            }
        }

        return $score;
    }

    /**
     * Calcule le score de vente basé sur les signaux techniques négatifs
     *
     * Évalue 6 signaux techniques pour déterminer l'urgence de vendre :
     * 1. Tendance baissière des moyennes mobiles
     * 2. Objectif de gain atteint (take-profit)
     * 3. Seuil de perte atteint (stop-loss) - score double
     * 4. Chute rapide récente
     * 5. Fear & Greed très élevé (euphorie dangereuse)
     * 6. Prix sous la tendance long terme
     *
     * @param array $indicators Tous les indicateurs techniques calculés
     * @param int $userProfile Profil de risque pour seuils personnalisés
     * @return int Score de vente (0-7, stop-loss compte double)
     */
    private function calculateSellScore(array $indicators, int $userProfile): int
    {
        $score = 0;
        $settings = $this->getProfileSettings($userProfile);

        // Signal 1: Tendance baissière des moyennes mobiles (alignement bearish)
        if ($indicators['current_price'] < $indicators['ma_short'] &&
            $indicators['ma_short'] < $indicators['ma_medium']) {
            $score++;
        }

        // Signal 2: Take profit atteint (objectif de gain personnel)
        if ($indicators['performance_percent'] >= $settings['take_profit']) {
            $score++;
        }

        // Signal 3: Stop loss atteint (protection contre les pertes)
        if ($indicators['performance_percent'] <= $settings['stop_loss']) {
            $score += 2; // Score double pour stop loss (plus urgent)
        }

        // Signal 4: Chute rapide récente (momentum très négatif)
        if ($indicators['change_1h'] < $this->getSignalConfig('rapidDropThreshold')) {
            $score++;
        }

        // Signal 5: Fear & Greed très élevé (euphorie = signal de vente)
        if ($indicators['fear_greed'] !== null &&
            $indicators['fear_greed'] > $this->getSignalConfig('fearGreedSellMin')) {
            $score++;
        }

        // Signal 6: Prix sous la moyenne long terme (tendance baissière confirmée)
        if ($indicators['current_price'] < $indicators['ma_long']) {
            $score++;
        }

        return $score;
    }

    /**
     * Prend la décision finale de trading basée sur les scores calculés
     *
     * Logique de décision :
     * 1. SELL a priorité sur BUY (protection du capital)
     * 2. Seuils configurables selon le profil de risque
     * 3. HOLD par défaut si aucun signal suffisant
     *
     * @param int $buyScore Score d'achat calculé
     * @param int $sellScore Score de vente calculé
     * @param int $userProfile Profil de risque pour seuils personnalisés
     * @return string Décision finale : 'BUY', 'SELL' ou 'HOLD'
     */
    private function makeDecision(int $buyScore, int $sellScore, int $userProfile): string
    {
        $settings = $this->getProfileSettings($userProfile);

        // La vente a priorité sur l'achat (protection du capital)
        if ($sellScore >= $settings['min_sell_signals']) {
            return 'SELL';
        }

        if ($buyScore >= $settings['min_buy_signals']) {
            return 'BUY';
        }

        return 'HOLD';
    }

    /**
     * Récupère les paramètres de trading personnalisés selon le profil de risque
     *
     * Chaque profil a ses propres seuils :
     * - take_profit : Objectif de gain (%)
     * - stop_loss : Seuil de perte acceptable (%)
     * - min_buy_signals : Nombre minimum de signaux pour acheter
     * - min_sell_signals : Nombre minimum de signaux pour vendre
     *
     * @param int $userProfile Profil de risque (1=Conservateur, 2=Modéré, 3=Agressif)
     * @return array Paramètres de trading pour ce profil
     */
    private function getProfileSettings(int $userProfile): array
    {
        return Yii::$app->params['crypto_alerts']['tradingAdvice'][$userProfile] ?? [
            'take_profit' => 20.0,
            'stop_loss' => -10.0,
            'min_buy_signals' => 3,
            'min_sell_signals' => 2
        ];
    }

    /**
     * Récupère les configurations des moyennes mobiles depuis les paramètres
     *
     * Période courte pour signaux rapides (défaut: 12 points = 1h sur grille 5min)
     */
    private function getMAShort(): int
    {
        return Yii::$app->params['crypto_alerts']['movingAverages']['short'] ?? 12;
    }

    /**
     * Période moyenne pour tendance intermédiaire (défaut: 48 points = 4h)
     */
    private function getMAMedium(): int
    {
        return Yii::$app->params['crypto_alerts']['movingAverages']['medium'] ?? 48;
    }

    /**
     * Période longue pour tendance de fond (défaut: 288 points = 24h)
     */
    private function getMALong(): int
    {
        return Yii::$app->params['crypto_alerts']['movingAverages']['long'] ?? 288;
    }

    /**
     * Récupère les périodes temporelles en secondes pour calculs de variation
     */
    private function getPeriod1H(): int
    {
        return Yii::$app->params['crypto_alerts']['periods']['1h'] ?? 3600;
    }

    private function getPeriod4H(): int
    {
        return Yii::$app->params['crypto_alerts']['periods']['4h'] ?? 14400;
    }

    private function getPeriod24H(): int
    {
        return Yii::$app->params['crypto_alerts']['periods']['24h'] ?? 86400;
    }

    private function getPeriod7D(): int
    {
        return Yii::$app->params['crypto_alerts']['periods']['7d'] ?? 604800;
    }

    /**
     * Récupère les seuils de signaux techniques depuis la configuration
     *
     * @param string $key Clé du paramètre à récupérer
     * @return mixed Valeur du paramètre ou null si non trouvé
     */
    private function getSignalConfig(string $key)
    {
        return Yii::$app->params['crypto_alerts']['signals'][$key] ?? null;
    }

    /**
     * Récupère l'indice Fear & Greed depuis le cache
     *
     * Utilise le service de données crypto pour récupérer l'indice
     * avec gestion intelligente du cache et des fallbacks.
     *
     * @return int|null Indice Fear & Greed (0-100) ou null si indisponible
     */
    private function getFearAndGreedFromCache(): ?int
    {
        $cryptoService = new CryptoDataService();
        return $cryptoService->getFearAndGreedIndex();
    }
}