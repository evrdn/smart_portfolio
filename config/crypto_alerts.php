<?php

/**
 * Configuration des alertes et conseils crypto
 * Fichier: config/crypto_alerts.php
 */

return [

    // Seuils de variation brutale par profil de risque (en %)
    'brutalChange' => [
        1 => 3,  // défensif: ±3%
        2 => 5,  // neutre: ±5%
        3 => 8   // agressif: ±8%
    ],

    // Seuils d'alertes de position par profil (gain/perte en %)
    'positionAlerts' => [
        1 => [  // défensif
            'gain' => 15,   // Alerte si gain ≥ 15%
            'loss' => -8    // Alerte si perte ≤ -8%
        ],
        2 => [  // neutre
            'gain' => 25,   // Alerte si gain ≥ 25%
            'loss' => -15   // Alerte si perte ≤ -15%
        ],
        3 => [  // agressif
            'gain' => 40,   // Alerte si gain ≥ 40%
            'loss' => -25   // Alerte si perte ≤ -25%
        ]
    ],

    // Paramètres pour les conseils de trading
    'tradingAdvice' => [
        1 => [  // défensif
            'take_profit' => 10.0,      // Prendre bénéfices à +10%
            'stop_loss' => -5.0,        // Stop loss à -5%
            'min_buy_signals' => 3,     // Min 3 signaux pour acheter
            'min_sell_signals' => 2     // Min 2 signaux pour vendre
        ],
        2 => [  // neutre
            'take_profit' => 20.0,      // Prendre bénéfices à +20%
            'stop_loss' => -10.0,       // Stop loss à -10%
            'min_buy_signals' => 3,     // Min 3 signaux pour acheter
            'min_sell_signals' => 2     // Min 2 signaux pour vendre
        ],
        3 => [  // agressif
            'take_profit' => 30.0,      // Prendre bénéfices à +30%
            'stop_loss' => -15.0,       // Stop loss à -15%
            'min_buy_signals' => 2,     // Min 2 signaux pour acheter (plus rapide)
            'min_sell_signals' => 2     // Min 2 signaux pour vendre
        ]
    ],

    // Durées de cooldown (en secondes)
    'cooldowns' => [
        'brutalChange' => 3600,     // 1 heure - éviter spam brutal change
        'positionAlert' => 86400,   // 24 heures - éviter spam alertes position
        'adviceChange' => 1800      // 30 min - éviter spam changements conseil
    ],

    // Configuration des moyennes mobiles (en nombre de points de 5 minutes)
    'movingAverages' => [
        'short' => 12,   // 1 heure (12 × 5min)
        'medium' => 48,  // 4 heures (48 × 5min)
        'long' => 288    // 24 heures (288 × 5min)
    ],

    // Périodes pour calculs de variations (en secondes)
    'periods' => [
        '1h' => 3600,      // 1 heure
        '4h' => 14400,     // 4 heures
        '24h' => 86400,    // 24 heures
        '7d' => 604800     // 7 jours
    ],

    // Configuration Fear & Greed
    'fearGreed' => [
        'cacheDuration' => 21600,   // 6 heures
        'defaultValue' => 50,       // Valeur neutre par défaut
        'cacheKey' => 'fear_greed_index'
    ],

    // Seuils de signaux pour conseils (utilisés dans le scoring)
    'signals' => [
        'volatilityThreshold' => 5.0,  // Seuil de volatilité acceptable (%)
        'fearGreedBuyMax' => 70,        // Max Fear & Greed pour acheter
        'fearGreedSellMin' => 80,       // Min Fear & Greed pour vendre
        'rapidDropThreshold' => -3.0,   // Seuil de chute rapide (%)
        'moderateGainMin' => -2.0,      // Min variation 24h pour achat
        'moderateGainMax' => 5.0        // Max variation 24h pour achat
    ]

];