<?php

namespace app\components;

use app\models\PriceHistoryCrypto;
use app\models\WalletCrypto;
use Yii;

/**
 * Service de calculs et analyses des cryptomonnaies
 *
 * Ce service fournit des fonctionnalités de calcul et d'analyse pour les portefeuilles
 * de cryptomonnaies, incluant :
 * - Calcul des valeurs totales et individuelles des positions
 * - Conversion de devises (USD vers EUR)
 * - Analyse des tendances de prix (hausse/baisse)
 * - Optimisation des requêtes pour traiter plusieurs cryptos simultanément
 *
 * Le service est conçu pour être performant en minimisant le nombre de requêtes
 * à la base de données et en groupant les calculs par lots.
 *
 * @package app\components
 * @author Votre nom
 * @since 1.0
 */
class CryptoService
{
    /**
     * Calcule les valeurs totales et individuelles d'un ensemble de wallets crypto
     *
     * Cette méthode optimisée traite plusieurs wallets en une seule requête pour :
     * - Récupérer les deux derniers prix de chaque cryptomonnaie
     * - Calculer les valeurs individuelles et totale dans la devise demandée
     * - Déterminer les tendances de prix (hausse/baisse)
     * - Appliquer la conversion de devise si nécessaire
     *
     * Optimisations :
     * - Une seule requête pour tous les prix nécessaires
     * - Groupement par cryptocurrency_id pour éviter les requêtes multiples
     * - Cache des taux de change avec fallback intelligent
     *
     * @param array $walletsCrypto Tableau d'objets WalletCrypto à traiter
     * @param string $currency Devise de conversion ('usd' ou 'eur')
     * @return array Tableau contenant :
     *   - [0] float $totalValue : Valeur totale du portefeuille
     *   - [1] array $individualPrices : Prix unitaires par wallet_id
     *   - [2] array $individualValues : Valeurs par wallet_id
     *   - [3] float $rate : Taux de conversion appliqué
     *   - [4] string $source : Source du taux ('api', 'cache', 'default')
     *   - [5] array $priceTendencies : Tendances par wallet_id (true=hausse, false=baisse, null=indéterminé)
     */
    public function actionComputeCryptoValues($walletsCrypto, $currency)
    {
        // Extraction des IDs uniques des cryptomonnaies à traiter
        $cryptoIds = array_map(fn($walletCrypto) => $walletCrypto->crypto_id, $walletsCrypto);

        // 1. Sous-requête optimisée pour récupérer les deux derniers prix de chaque crypto
        $priceHistory = (new \yii\db\Query())
            ->select(['phc.cryptocurrency_id', 'phc.price_usd', 'phc.price_timestamp'])
            ->from(['phc' => 'price_history_crypto'])
            ->where(['cryptocurrency_id' => $cryptoIds])
            ->orderBy(['phc.cryptocurrency_id' => SORT_ASC, 'phc.price_timestamp' => SORT_DESC]);

        $rawRows = $priceHistory->all();

        // 2. Extraction et organisation des deux derniers prix par cryptomonnaie
        $latestAndPrevious = [];
        foreach ($rawRows as $row) {
            $cid = $row['cryptocurrency_id'];
            if (!isset($latestAndPrevious[$cid])) {
                // Premier prix trouvé = le plus récent
                $latestAndPrevious[$cid] = ['latest' => $row['price_usd'], 'previous' => null];
            } elseif ($latestAndPrevious[$cid]['previous'] === null) {
                // Deuxième prix trouvé = l'avant-dernier
                $latestAndPrevious[$cid]['previous'] = $row['price_usd'];
            }
            // On ignore les prix suivants car on ne veut que les 2 derniers
        }

        // 3. Gestion du taux de conversion selon la devise demandée
        if ($currency === 'eur') {
            [$rate, $source] = (new CryptoDataService())->getUsdToEurRate();
        } else {
            $rate = 1; // Pas de conversion pour USD
            $source = "N/A";
        }

        // 4. Initialisation des variables de résultat
        $totalValue = 0;
        $individualPrices = [];
        $individualValues = [];
        $priceTendencies = [];

        // 5. Calcul des valeurs pour chaque wallet
        foreach ($walletsCrypto as $walletCrypto) {
            $cryptoId = $walletCrypto->crypto_id;
            $quantity = $walletCrypto->amount;

            // Vérification de la disponibilité des données de prix
            if (!isset($latestAndPrevious[$cryptoId]['latest'])) {
                // Pas de données de prix disponibles pour cette crypto
                $individualValues[$walletCrypto->id] = null;
                $priceTendencies[$walletCrypto->id] = null;
                continue;
            }

            $priceUsd = $latestAndPrevious[$cryptoId]['latest'];
            $previousUsd = $latestAndPrevious[$cryptoId]['previous'];

            // Calcul du prix et de la valeur dans la devise demandée
            $price = $priceUsd * $rate;
            $value = $quantity * $price;

            // Stockage des résultats individuels
            $individualPrices[$walletCrypto->id] = $price;
            $individualValues[$walletCrypto->id] = $value;

            // Détermination de la tendance de prix (hausse/baisse/indéterminé)
            $priceTendencies[$walletCrypto->id] = ($previousUsd === null) ? null : ($priceUsd >= $previousUsd);

            // Cumul pour la valeur totale du portefeuille
            $totalValue += $value;
        }

        return [$totalValue, $individualPrices, $individualValues, $rate, $source, $priceTendencies];
    }

}