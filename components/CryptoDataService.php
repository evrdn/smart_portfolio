<?php

namespace app\components;

use app\models\Cryptocurrency;
use app\models\Exchange;
use app\models\PriceHistoryCrypto;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Throwable;
use Yii;

/**
 * Service de collecte et gestion des données cryptomonnaies depuis les APIs externes
 *
 * Ce service centralise toutes les interactions avec les APIs externes (CoinGecko, Alternative.me)
 * pour récupérer et maintenir à jour :
 * - Les informations de base des cryptomonnaies (nom, symbole, logo)
 * - Les données des plateformes d'échange (exchanges)
 * - L'historique des prix en temps réel et historique
 * - L'indice Fear & Greed du marché
 * - Les taux de change USD/EUR
 *
 * Fonctionnalités principales :
 * - Gestion intelligente du cache pour limiter les appels API
 * - Système de fallback en cas d'indisponibilité des APIs
 * - Rate limiting et gestion d'erreurs robuste
 * - Stockage optimisé des prix sur grille temporelle (5 minutes)
 *
 * @package app\components
 * @author Votre nom
 * @since 1.0
 */
class CryptoDataService
{
    /**
     * Client HTTP Guzzle pour les appels API
     * @var Client
     */
    private Client $client;

    /**
     * URL de base de l'API CoinGecko
     * @var string
     */
    private $baseUrl = 'https://api.coingecko.com/api/v3/';

    /**
     * Initialise le service avec la configuration HTTP optimisée
     *
     * Configure le client Guzzle avec :
     * - Timeout de 10 secondes pour éviter les blocages
     * - Headers appropriés pour identifier l'application
     * - URL de base pour l'API CoinGecko
     */
    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => 10.0,
            'headers' => [
                'Accept' => 'application/json',
                'User-Agent' => 'SmartPortfolioManager/1.0 (+https://yourdomain.example)'
            ],
        ]);
    }

    /**
     * Récupère et met à jour les top cryptomonnaies depuis CoinGecko
     *
     * Cette méthode récupère les cryptomonnaies les plus importantes
     * classées par capitalisation boursière et met à jour la base de données
     * avec leurs informations de base (nom, symbole, logo).
     *
     * @param int $limit Nombre maximum de cryptos à récupérer (défaut: 100)
     * @return void
     * @throws \Exception En cas d'erreur API ou de sauvegarde
     */
    public function fetchTopCryptos(int $limit = 100): void
    {
        try {
            $response = $this->client->get("coins/markets", [
                'query' => [
                    'vs_currency' => 'usd',
                    'order' => 'market_cap_desc',
                    'per_page' => $limit,
                    'page' => 1,
                    'sparkline' => 'false'
                ]
            ]);

            $data = json_decode($response->getBody()->getContents(), true);

            foreach ($data as $coin) {
                // Recherche existant ou création nouveau modèle
                $model = Cryptocurrency::findOne(['id_coingecko' => $coin['id']]) ?? new Cryptocurrency();

                $model->id_coingecko = $coin['id'];
                $model->name = $coin['name'];
                $model->symbol = strtoupper($coin['symbol']);
                $model->logo = $coin['image'];

                if (!$model->save()) {
                    throw new \Exception("Erreur crypto : " . json_encode($model->errors));
                }
            }
        } catch (RequestException $e) {
            throw new \Exception("Erreur Guzzle (cryptos) : " . $e->getMessage());
        }
    }

    /**
     * Récupère et met à jour les principales plateformes d'échange depuis CoinGecko
     *
     * Collecte les informations des exchanges les plus fiables incluant
     * leur nom, logo, URL et score de confiance pour permettre aux utilisateurs
     * de choisir des plateformes sécurisées.
     *
     * @param int $limit Nombre maximum d'exchanges à récupérer (défaut: 30)
     * @return void
     * @throws \Exception En cas d'erreur API ou de sauvegarde
     */
    public function fetchTopExchanges(int $limit = 30): void
    {
        try {
            $response = $this->client->get("exchanges", [
                'query' => [
                    'per_page' => $limit,
                    'page' => 1
                ]
            ]);

            $data = json_decode($response->getBody()->getContents(), true);

            foreach ($data as $exchange) {
                // Recherche existant ou création nouveau modèle
                $model = Exchange::findOne(['id_coingecko' => $exchange['id']]) ?? new Exchange();

                $model->id_coingecko = $exchange['id'];
                $model->name = $exchange['name'];
                $model->logo = $exchange['image'];
                $model->url = $exchange['url'] ?? null;
                $model->trust_score = $exchange['trust_score'] ?? null;

                if (!$model->save()) {
                    throw new \Exception("Erreur exchange : " . json_encode($model->errors));
                }
            }
        } catch (RequestException $e) {
            throw new \Exception("Erreur Guzzle (exchanges) : " . $e->getMessage());
        }
    }

    /**
     * Récupère l'historique initial des prix des dernières 24h pour toutes les cryptos
     *
     * Cette méthode est utilisée lors de l'initialisation du système ou pour
     * reconstituer des données manquantes. Elle récupère les prix historiques
     * et les aligne sur une grille temporelle de 5 minutes pour optimiser
     * le stockage et les calculs d'analyse.
     *
     * Attention : cette méthode fait beaucoup d'appels API et respecte
     * le rate limiting avec des pauses entre chaque crypto.
     *
     * @return void
     */
    public function fetchInitialPriceHistory()
    {
        $cryptos = Cryptocurrency::find()->all();
        foreach ($cryptos as $crypto) {
            try {
                $response = $this->client->get("coins/{$crypto->id_coingecko}/market_chart", [
                    'query' => [
                        'vs_currency' => 'usd',
                        'days' => 1
                    ],
                    'headers' => [
                        'Accept' => 'application/json',
                        'User-Agent' => 'MyCryptoApp/1.0'
                    ]
                ]);

                $data = json_decode($response->getBody()->getContents(), true);
                $prices = $data['prices'] ?? [];

                foreach ($prices as [$timestampMs, $price]) {
                    // Alignement sur grille 5 minutes (300 secondes)
                    $timestamp = (int)round($timestampMs / 1000 / 300) * 300;
                    $this->savePricePoint($crypto->id, $timestamp, $price);
                }

            } catch (\Exception $e) {
                $errorMsg = $e->getMessage();
                \Yii::error("Erreur init historique pour {$crypto->id_coingecko} : " . $errorMsg);

                // Gestion spéciale pour rate limiting
                if (strpos($errorMsg, '429') !== false || strpos($errorMsg, 'rate') !== false) {
                    echo "⚠️ Rate limit détecté pour {$crypto->id_coingecko}, pause de 20s...\n";
                    sleep(20); // Pause plus longue pour rate limit
                }
            }

            usleep(12000_000); // 12 secondes entre chaque crypto pour respecter rate limits
        }
    }

    /**
     * Récupère l'indice Fear & Greed du marché crypto avec cache intelligent
     *
     * L'indice Fear & Greed (0-100) reflète les sentiments du marché :
     * - 0-25 : Extreme Fear (peur extrême)
     * - 25-45 : Fear (peur)
     * - 45-55 : Neutral (neutre)
     * - 55-75 : Greed (avidité)
     * - 75-100 : Extreme Greed (avidité extrême)
     *
     * Système de fallback à 3 niveaux :
     * 1. Cache valide (6h)
     * 2. Ancien cache (même expiré)
     * 3. Valeur par défaut (50 = neutre)
     *
     * @return int|null Valeur de l'indice (0-100) ou null en cas d'échec total
     */
    public function getFearAndGreedIndex(): ?int
    {
        $cacheKey = 'fear_greed_index';
        $cacheDuration = 21600; // 6 heures
        $defaultValue = 50; // Valeur neutre par défaut

        // 1. Essayer le cache d'abord
        $cached = Yii::$app->cache->get($cacheKey);
        if ($cached !== false) {
            Yii::debug("Fear & Greed depuis cache: {$cached}");
            return $cached;
        }

        // 2. Cache expiré, récupérer depuis l'API
        try {
            $response = $this->client->get("https://api.alternative.me/fng/");
            $data = json_decode($response->getBody()->getContents(), true);

            if (isset($data['data'][0]['value'])) {
                $value = (int) $data['data'][0]['value'];

                // Mettre en cache
                Yii::$app->cache->set($cacheKey, $value, $cacheDuration);
                Yii::info("Fear & Greed mis en cache: {$value}");

                return $value;
            }

            // Pas de données valides, essayer l'ancien cache (même expiré)
            return $this->getFallbackValue($cacheKey, $defaultValue);

        } catch (\Exception $e) {
            Yii::error("Fear & Greed API error: " . $e->getMessage());

            // En cas d'erreur, essayer l'ancien cache (même expiré)
            return $this->getFallbackValue($cacheKey, $defaultValue);
        }
    }

    /**
     * Récupère une valeur de fallback pour l'indice Fear & Greed
     *
     * Stratégie de récupération en cas d'échec de l'API :
     * 1. Tenter de récupérer l'ancienne valeur cachée (ignore l'expiration)
     * 2. Si aucune valeur disponible, utiliser la valeur par défaut
     *
     * @param string $cacheKey Clé de cache à vérifier
     * @param int $defaultValue Valeur par défaut si rien n'est trouvé
     * @return int|null Valeur de fallback ou null
     */
    private function getFallbackValue(string $cacheKey, int $defaultValue): ?int
    {
        // Essayer de récupérer une ancienne valeur (ignore l'expiration)
        $oldValue = Yii::$app->cache->get($cacheKey);
        if ($oldValue !== false) {
            Yii::warning("Utilisation ancienne valeur Fear & Greed: {$oldValue}");
            return $oldValue;
        }

        // Aucune valeur disponible, retourner la valeur par défaut
        Yii::warning("Utilisation valeur par défaut Fear & Greed: {$defaultValue}");
        return $defaultValue;
    }

    /**
     * Récupère et insère les prix actuels de toutes les cryptomonnaies en une seule requête
     *
     * Cette méthode optimise la collecte de prix en récupérant tous les prix
     * en un seul appel API au lieu de faire une requête par crypto.
     * Les prix sont alignés sur une grille temporelle de 5 minutes pour
     * faciliter les analyses et éviter les doublons.
     *
     * Utilisée par le processus automatique de mise à jour des prix.
     *
     * @return void
     */
    public function insertCurrentPrices()
    {
        $cryptos = Cryptocurrency::find()->all();
        // Création de la liste des IDs CoinGecko séparés par virgules
        $ids = implode(',', array_map(fn($c) => $c->id_coingecko, $cryptos));

        try {
            $response = $this->client->get("simple/price", [
                'query' => [
                    'ids' => $ids,
                    'vs_currencies' => 'usd'
                ]
            ]);

            $data = json_decode($response->getBody()->getContents(), true);
            // Alignement du timestamp sur grille 5 minutes (300 secondes)
            $timestamp = floor(time() / 300) * 300;

            foreach ($cryptos as $crypto) {
                if (!isset($data[$crypto->id_coingecko]['usd'])) {
                    \Yii::warning("Prix manquant pour {$crypto->id_coingecko}");
                    continue;
                }
                $this->savePricePoint($crypto->id, $timestamp, $data[$crypto->id_coingecko]['usd']);
            }

        } catch (\Exception $e) {
            \Yii::error("Erreur prix courant : " . $e->getMessage());
        }
    }

    /**
     * Sauvegarde un point de prix dans l'historique en évitant les doublons
     *
     * Cette méthode vérifie l'existence d'un prix pour le même timestamp
     * avant insertion pour éviter les doublons lors des collectes multiples.
     *
     * @param int $cryptoId ID de la cryptomonnaie en base
     * @param int $timestamp Timestamp Unix aligné sur grille 5 minutes
     * @param float $price Prix en USD
     * @return void
     */
    private function savePricePoint(int $cryptoId, int $timestamp, float $price): void
    {
        // Vérification d'existence pour éviter les doublons
        $exists = PriceHistoryCrypto::find()
            ->where(['cryptocurrency_id' => $cryptoId, 'price_timestamp' => $timestamp])
            ->exists();

        if ($exists) return;

        $model = new PriceHistoryCrypto([
            'cryptocurrency_id' => $cryptoId,
            'price_timestamp' => $timestamp,
            'price_usd' => $price
        ]);

        if (!$model->save()) {
            \Yii::error("Erreur insertion historique : " . json_encode($model->errors));
        }
    }

    /**
     * Force la mise à jour du taux de change via API
     *
     * Cette méthode est utilisée exclusivement par le cron job
     * pour récupérer un nouveau taux depuis l'API et le mettre en cache.
     *
     * @return array [taux_float, source_string]
     */
    public function forceUpdateExchangeRate(): array
    {
        $cacheKey = 'usd_to_eur_rate';
        $cacheDuration = 14400; // 4 heures (plus que 3h du cron)
        $defaultRate = Yii::$app->params['defaultUsdToEurRate'] ?? 1.05;

        try {
            $client = new Client(['timeout' => 10]);
            $response = $client->request('GET', 'https://api.coingecko.com/api/v3/simple/price', [
                'query' => ['ids' => 'usd', 'vs_currencies' => 'eur'],
                'headers' => [
                    'User-Agent' => 'SmartPortfolioManager/1.0'
                ]
            ]);

            $data = json_decode($response->getBody(), true);
            $rate = $data['usd']['eur'] ?? null;

            if ($rate === null) {
                throw new \RuntimeException('Données de taux manquantes dans réponse API.');
            }

            // Mise en cache avec durée longue
            Yii::$app->cache->set($cacheKey, $rate, $cacheDuration);

            // Backup pour sécurité (garde 7 jours)
            Yii::$app->cache->set($cacheKey . '_backup', $rate, 604800);

            Yii::info("Taux EUR/USD forcé via API: {$rate}");
            return [$rate, 'api'];

        } catch (\Throwable $e) {
            Yii::error("Erreur forceUpdateExchangeRate: " . $e->getMessage());

            // Fallback sur backup si dispo
            $backup = Yii::$app->cache->get($cacheKey . '_backup');
            if ($backup !== false) {
                Yii::$app->cache->set($cacheKey, $backup, $cacheDuration);
                return [$backup, 'backup'];
            }

            // Ultime fallback
            Yii::$app->cache->set($cacheKey, $defaultRate, $cacheDuration);
            return [$defaultRate, 'default'];
        }
    }

    /**
     * Récupère le taux de change USD/EUR depuis le cache uniquement
     *
     * Cette méthode ne fait PLUS d'appel API - elle utilise uniquement le cache
     * alimenté par le cron job toutes les 3 heures.
     *
     * @return array Tableau [taux_float, source_string]
     */
    public function getUsdToEurRate(): array
    {
        $cacheKey = 'usd_to_eur_rate';
        $defaultRate = Yii::$app->params['defaultUsdToEurRate'] ?? 1.05;

        // 1. Essayer le cache principal (alimenté par cron)
        $cached = Yii::$app->cache->get($cacheKey);
        if ($cached !== false) {
            Yii::debug("EUR/USD rate depuis cache: {$cached}");
            return [$cached, 'cache'];
        }

        // 2. Fallback sur backup (si le cache principal a expiré)
        $backup = Yii::$app->cache->get($cacheKey . '_backup');
        if ($backup !== false) {
            Yii::warning("Cache principal expiré - utilisation backup: {$backup}");
            // Remettre en cache principal pour éviter re-backup
            Yii::$app->cache->set($cacheKey, $backup, 3600);
            return [$backup, 'backup_cache'];
        }

        // 3. Ultime fallback : valeur par défaut
        Yii::error("Aucun taux disponible - utilisation défaut: {$defaultRate}");
        Yii::$app->cache->set($cacheKey, $defaultRate, 3600);
        return [$defaultRate, 'default'];
    }

}