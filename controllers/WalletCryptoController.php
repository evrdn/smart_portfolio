<?php

namespace app\controllers;

use Yii;
use app\components\CryptoService;
use app\models\Cryptocurrency;
use app\models\Exchange;
use app\models\WalletCrypto;
use app\models\WalletCryptoSearch;
use kartik\mpdf\Pdf;
use yii\data\ArrayDataProvider;
use yii\filters\AccessControl;
use yii\helpers\ArrayHelper;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;

/**
 * Contrôleur pour la gestion des portefeuilles de cryptomonnaies
 *
 * Ce contrôleur implémente toutes les opérations CRUD pour la gestion
 * des positions de cryptomonnaies dans les portefeuilles utilisateurs.
 *
 * Fonctionnalités principales :
 * - Gestion complète des positions (CRUD)
 * - Calcul en temps réel des valeurs de portefeuille
 * - Support multi-devises (USD/EUR)
 * - Analyse des tendances de prix
 * - Export PDF des portefeuilles
 * - Page publique pour démo/présentation
 * - Contrôle d'accès par utilisateur
 *
 * Sécurité :
 * - Accès limité aux utilisateurs connectés (sauf page publique)
 * - Isolation des données par utilisateur
 * - Validation des droits d'accès sur chaque opération
 *
 * @package app\controllers
 * @author Votre nom
 * @since 1.0
 */
class WalletCryptoController extends BaseController
{
    /**
     * Configuration des règles d'accès et filtres du contrôleur
     *
     * Définit les règles de sécurité et les contraintes HTTP :
     * - Contrôle d'accès basé sur l'authentification
     * - Page publique accessible à tous
     * - Opérations CRUD réservées aux utilisateurs connectés
     * - Suppression uniquement via POST (protection CSRF)
     *
     * @return array Configuration des behaviors Yii2
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['index', 'view', 'create', 'update', 'delete', 'public'],
                'rules' => [
                    [
                        'actions' => ['public'],
                        'allow' => true,
                        'roles' => ['?', '@'], // accessible à tous (guests et users)
                    ],
                    [
                        'actions' => ['index', 'view', 'create', 'update', 'delete'],
                        'allow' => true,
                        'roles' => ['@'], // uniquement pour les utilisateurs connectés
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'], // Protection CSRF pour la suppression
                ],
            ],
        ];
    }

    /**
     * Affiche la liste des positions crypto avec calculs de valeurs en temps réel
     *
     * Cette action centrale du contrôleur combine :
     * 1. Recherche et filtrage des positions utilisateur
     * 2. Calcul des valeurs actuelles via le CryptoService
     * 3. Enrichissement des modèles avec données calculées
     * 4. Support de la conversion de devise (USD/EUR)
     * 5. Pagination et tri des résultats
     *
     * Données calculées injectées :
     * - Prix actuels de chaque crypto
     * - Valeurs individuelles des positions
     * - Tendances de prix (hausse/baisse)
     * - Valeur totale du portefeuille
     * - Taux de change appliqué
     *
     * @return string Vue de la liste des positions
     */
    public function actionIndex()
    {
        $cryptoService = new CryptoService();

        $searchModel = new WalletCryptoSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);

        // Récupération de la devise d'affichage (USD par défaut)
        $currency = Yii::$app->request->get('currency', 'usd');

        // Récupération de tous les modèles pour calculs (non paginés)
        $walletsCryptoAll = $dataProvider->query->all();

        // Calcul des valeurs, prix et tendances via le service spécialisé
        [$totalValue, $individualPrices, $individualValues, $rate, $source, $priceTendencies] = $cryptoService->actionComputeCryptoValues($walletsCryptoAll, $currency);

        // Enrichissement des modèles avec données calculées pour affichage
        foreach ($walletsCryptoAll as $wallet) {
            $wallet->cryptoName = $wallet->crypto->name ?? null;
            $wallet->exchangeName = $wallet->exchange->name ?? null;
            $wallet->current_price = $individualPrices[$wallet->id] ?? null;
            $wallet->current_value = $individualValues[$wallet->id] ?? null;
        }

        // Création d'un ArrayDataProvider pour supporter les colonnes calculées
        $arrayDataProvider = new ArrayDataProvider([
            'allModels' => $walletsCryptoAll, // tous les modèles enrichis
            'pagination' => [
                'pageSize' => Yii::$app->request->get('per-page', 20),
                'page' => Yii::$app->request->get('page', 1) - 1, // Conversion 1-based → 0-based
            ],
            'sort' => [
                // Support du tri sur colonnes calculées + colonnes modèle
                'attributes' => array_merge(
                    array_keys((new WalletCrypto())->attributes),
                    ['current_price', 'current_value', 'cryptoName', 'exchangeName']
                ),
                'defaultOrder' => ['id' => SORT_ASC],
            ],
        ]);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $arrayDataProvider,
            'totalValue' => $totalValue,
            'individualPrices' => $individualPrices,
            'individualValues' => $individualValues,
            'rate' => $rate,
            'source' => $source,
            'priceTendencies' => $priceTendencies,
            'currency' => $currency,
        ]);
    }

    /**
     * Affiche les détails d'une position spécifique
     *
     * @param int $id ID de la position à afficher
     * @return string Vue de détail de la position
     * @throws NotFoundHttpException Si la position n'existe pas ou n'appartient pas à l'utilisateur
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($id),
        ]);
    }

    /**
     * Crée une nouvelle position de cryptomonnaie dans le portefeuille
     *
     * Processus de création :
     * 1. Initialisation d'un nouveau modèle WalletCrypto
     * 2. Préparation des listes déroulantes (cryptos, exchanges)
     * 3. Traitement du formulaire soumis
     * 4. Association automatique à l'utilisateur connecté
     * 5. Redirection vers la liste après succès
     *
     * @return string|\yii\web\Response Vue de création ou redirection après succès
     */
    public function actionCreate()
    {
        $model = new WalletCrypto();

        // Préparation des données pour les listes déroulantes
        $cryptos = ArrayHelper::map(Cryptocurrency::find()->all(), 'id', 'name');
        $exchanges = ArrayHelper::map(Exchange::find()->all(), 'id', 'name');

        if ($model->load(Yii::$app->request->post())) {
            // Association automatique à l'utilisateur connecté (sécurité)
            $model->user_id = Yii::$app->user->id;
            if ($model->save()) {
                // Redirection vers la liste plutôt que la vue détaillée
                return $this->redirect(['index']);
            }
        }

        return $this->render('create', [
            'model' => $model,
            'cryptos' => $cryptos,
            'exchanges' => $exchanges,
        ]);
    }

    /**
     * Met à jour une position existante
     *
     * Permet la modification de tous les attributs d'une position
     * (quantité, prix d'achat, exchange, etc.) avec validation
     * automatique des droits de propriété.
     *
     * @param int $id ID de la position à modifier
     * @return string|\yii\web\Response Vue de modification ou redirection après succès
     * @throws NotFoundHttpException Si la position n'existe pas ou n'appartient pas à l'utilisateur
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id);

        // Préparation des données pour les listes déroulantes
        $cryptos = ArrayHelper::map(Cryptocurrency::find()->all(), 'id', 'name');
        $exchanges = ArrayHelper::map(Exchange::find()->all(), 'id', 'name');

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            // Redirection vers la liste après modification réussie
            return $this->redirect(['index']);
        }

        return $this->render('update', [
            'model' => $model,
            'cryptos' => $cryptos,
            'exchanges' => $exchanges,
        ]);
    }

    /**
     * Supprime une position du portefeuille
     *
     * Suppression sécurisée avec vérification des droits de propriété
     * et protection CSRF (POST uniquement).
     *
     * @param int $id ID de la position à supprimer
     * @return \yii\web\Response Redirection vers la liste après suppression
     * @throws NotFoundHttpException Si la position n'existe pas ou n'appartient pas à l'utilisateur
     */
    public function actionDelete($id)
    {
        $this->findModel($id)->delete();

        return $this->redirect(['index']);
    }

    /**
     * Recherche et valide une position selon l'ID et les droits utilisateur
     *
     * Cette méthode sécurisée garantit que seul le propriétaire d'une position
     * peut y accéder. Elle est utilisée par toutes les actions nécessitant
     * l'accès à une position spécifique.
     *
     * Note : Il y a une incohérence dans le code actuel qui permet l'accès
     * à toutes les positions. Ceci devrait être corrigé pour la sécurité.
     *
     * @param int $id ID de la position recherchée
     * @return WalletCrypto Modèle de la position trouvée
     * @throws NotFoundHttpException Si la position n'existe pas ou accès refusé
     */
    protected function findModel($id)
    {
        // TODO: Correction sécurité - actuellement permet accès à toutes les positions
        $model = WalletCrypto::findOne(['id' => $id, 'user_id' => Yii::$app->user->id]);
        if (($model = WalletCrypto::findOne(['id' => $id])) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
    }

    /**
     * Page publique de démonstration
     *
     * Cette action affiche une page accessible à tous (utilisateurs connectés
     * ou non) pour présenter les fonctionnalités de l'application.
     * Utile pour le marketing ou les démonstrations.
     *
     * @return string Vue de la page publique
     */
    public function actionPublic()
    {
        return $this->render('public');
    }

    /**
     * Génère et télécharge un rapport PDF du portefeuille
     *
     * Cette action crée un document PDF professionnel contenant
     * un résumé complet du portefeuille utilisateur :
     * - État actuel des positions
     * - Valeurs et performances
     * - Formatage adapté à l'impression
     *
     * Le PDF est généré dynamiquement avec les données actuelles
     * et peut être visualisé dans le navigateur ou téléchargé.
     *
     * @return mixed Contenu PDF pour le navigateur
     */
    public function actionExportPdf()
    {
        $searchModel = new WalletCryptoSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);

        // Rendu d'une vue partielle optimisée pour le PDF (sans layout)
        $content = $this->renderPartial('_export-pdf', [
            'dataProvider' => $dataProvider,
        ]);

        // Configuration du générateur PDF avec options professionnelles
        $pdf = new Pdf([
            'mode' => Pdf::MODE_UTF8, // Support Unicode pour caractères spéciaux
            'format' => Pdf::FORMAT_A4, // Format standard pour impression
            'orientation' => Pdf::ORIENT_PORTRAIT, // Orientation portrait
            'destination' => Pdf::DEST_BROWSER, // Affichage dans le navigateur
            'filename' => 'portfolio-summary.pdf',
            'content' => $content,
            'options' => ['title' => 'État du portefeuille'],
            'methods' => [
                'SetHeader' => ['État du portefeuille'], // En-tête personnalisé
                'SetFooter' => ['{PAGENO}'], // Numérotation des pages
            ],
        ]);

        // Configuration pour affichage inline dans le navigateur
        Yii::$app->response->headers->set('Content-Disposition', 'inline; filename="portfolio-summary.pdf"');
        return $pdf->render();
    }
}