<?php

namespace app\commands;

use yii\console\Controller;
use app\components\CryptoDataService;
use app\components\MainCryptoProcessor;

/**
 * Contrôleur console pour la gestion des données cryptomonnaies
 *
 * Ce contrôleur fournit des commandes en ligne de commande pour :
 * - Mettre à jour les données des cryptomonnaies et exchanges
 * - Récupérer l'historique initial des prix
 * - Exécuter l'analyse complète des cryptomonnaies avec alertes
 *
 * @package app\commands
 * @author Votre nom
 * @since 1.0
 */
class CryptoController extends Controller
{
    /**
     * Met à jour les données des top cryptomonnaies et exchanges
     *
     * Cette action récupère les informations de base des cryptomonnaies
     * les plus importantes ainsi que les données des principales plateformes
     * d'échange depuis les APIs externes.
     *
     * Usage: php yii crypto/update-data
     *
     * @return void
     */
    public function actionUpdateData()
    {
        $service = new CryptoDataService();
        $service->fetchTopCryptos();
        $service->fetchTopExchanges();

        echo "Cryptos et Exchanges mis à jour\n";
    }

    /**
     * Met à jour le taux de change EUR/USD via API externe
     *
     * Cette action est conçue pour être exécutée par un cron job
     * toutes les 3 heures pour maintenir un taux de change à jour
     * sans risquer de rate limiting sur les autres processus.
     *
     * Usage: php yii crypto/update-exchange-rate
     *
     * @return void
     */
    public function actionUpdateExchangeRate(): void
    {
        echo "🔄 Mise à jour taux de change EUR/USD...\n";

        try {
            $service = new CryptoDataService();
            [$rate, $source] = $service->forceUpdateExchangeRate();

            if ($source === 'api') {
                echo "✅ Taux mis à jour avec succès: {$rate} EUR/USD (source: API)\n";
            } else {
                echo "⚠️ Échec API - utilisation fallback: {$rate} EUR/USD (source: {$source})\n";
            }

        } catch (\Exception $e) {
            echo "❌ Erreur mise à jour taux: " . $e->getMessage() . "\n";
        }
    }

    /**
     * Récupère l'historique initial des prix des cryptomonnaies
     *
     * Cette action effectue une récupération en lot de l'historique
     * des prix des dernières 24 heures pour initialiser la base de données.
     * Généralement utilisée lors de la première installation ou pour
     * reconstituer des données manquantes.
     *
     * Usage: php yii crypto/fetch-initial-price-history
     *
     * @return void
     */
    public function actionFetchInitialPriceHistory()
    {
        $service = new CryptoDataService();
        $service->fetchInitialPriceHistory();

        echo "Historique prix Cryptos mis à jour (24 dernières heures, récupéré d'un coup)\n";
    }

    /**
     * Execute l'analyse crypto complète : récupération des prix + traitement des alertes
     *
     * Cette action combine deux processus critiques qui doivent être synchrones :
     * 1. Récupération et sauvegarde des prix actuels
     * 2. Traitement des alertes et génération des conseils
     *
     * Cette méthode est conçue pour être exécutée via un cron job de manière
     * régulière (ex: toutes les 5-15 minutes) pour maintenir les données
     * à jour et générer les alertes en temps réel.
     *
     * Usage: php yii crypto/run-crypto-analysis
     *
     * @return int Code de retour : 0 pour succès, 1 pour erreur
     * @throws \Exception En cas d'erreur durant le processus
     */
    public function actionRunCryptoAnalysis(): int
        // 2 fonctions ensemble pour rester synchrone dans le cron
    {
        echo "🚀 Début de l'analyse crypto complète...\n";

        try {
            // 1. Récupération des prix
            echo "📊 Récupération des prix...\n";
            $service = new CryptoDataService();
            $service->insertCurrentPrices();
            echo "✅ Prix récupérés et sauvegardés\n";

            // 2. Traitement et analyse
            echo "🎯 Traitement des alertes et conseils...\n";
            $processor = new MainCryptoProcessor();
            $processor->processAllNewPrices();
            echo "✅ Traitement terminé\n";

            echo "🎉 Analyse crypto terminée avec succès !\n";

        } catch (\Exception $e) {
            echo "❌ Erreur: " . $e->getMessage() . "\n";
            return 1; // Code d'erreur
        }

        return 0; // Succès
    }

}