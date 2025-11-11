<?php

namespace app\controllers;
use yii;
use app\models\User;
use app\models\UserSearch;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\filters\VerbFilter;

/**
 * Contrôleur d'administration des utilisateurs
 *
 * Ce contrôleur implémente les opérations CRUD pour la gestion des comptes utilisateurs
 * par les administrateurs de l'application. Il fournit une interface complète
 * pour visualiser, créer, modifier et supprimer les comptes utilisateurs.
 *
 * Fonctionnalités d'administration :
 * - Liste de tous les utilisateurs avec recherche et pagination
 * - Visualisation des détails d'un compte utilisateur
 * - Création de nouveaux comptes (avec scénario spécifique)
 * - Modification des informations utilisateur
 * - Suppression de comptes utilisateur
 *
 * Sécurité :
 * - Accès limité aux utilisateurs connectés uniquement
 * - Protection CSRF pour les suppressions
 * - Utilisation de scénarios pour la validation
 *
 * Note : Ce contrôleur est destiné à l'administration. Pour l'inscription
 * publique, voir SiteController::actionSignup().
 *
 * @package app\controllers
 * @author Votre nom
 * @since 1.0
 */
class UserController extends BaseController
{
    /**
     * Configuration des règles d'accès et filtres de sécurité
     *
     * Définit une politique d'accès restrictive :
     * - Seuls les utilisateurs connectés peuvent accéder à toutes les actions
     * - Suppression uniquement via POST (protection CSRF)
     *
     * @return array Configuration des behaviors Yii2
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['index', 'view', 'create', 'update', 'delete'],
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'], // autoriser uniquement les utilisateurs connectés
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'delete' => ['POST'], // Protection CSRF pour les suppressions
                ],
            ],
        ];
    }

    /**
     * Affiche la liste de tous les utilisateurs avec fonctionnalités de recherche
     *
     * Cette action fournit une interface d'administration complète pour
     * visualiser et filtrer la liste des utilisateurs enregistrés.
     *
     * Fonctionnalités :
     * - Pagination automatique des résultats
     * - Recherche et filtrage via UserSearch
     * - Tri sur les différentes colonnes
     *
     * @return string Vue de la liste des utilisateurs
     */
    public function actionIndex()
    {
        $searchModel = new UserSearch();
        $dataProvider = $searchModel->search($this->request->queryParams);

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * Affiche les détails complets d'un utilisateur spécifique
     *
     * @param int $id ID de l'utilisateur à afficher
     * @return string Vue de détail de l'utilisateur
     * @throws NotFoundHttpException Si l'utilisateur n'existe pas
     */
    public function actionView($id)
    {
        return $this->render('view', [
            'model' => $this->findModel($id),
        ]);
    }

    /**
     * Crée un nouveau compte utilisateur (interface d'administration)
     *
     * Cette action utilise le scénario 'create' qui peut avoir des règles
     * de validation différentes de l'inscription publique. Elle permet
     * aux administrateurs de créer des comptes avec des privilèges spécifiques.
     *
     * Processus de création :
     * 1. Initialisation du modèle avec scénario 'create'
     * 2. Chargement des valeurs par défaut si GET
     * 3. Traitement du formulaire si POST
     * 4. Redirection vers la vue détaillée après succès
     *
     * @return string|\yii\web\Response Vue de création ou redirection après succès
     */
    public function actionCreate()
    {
        // Utilisation du scénario 'create' pour validation spécifique admin
        $model = new User(['scenario' => 'create']);

        if ($this->request->isPost) {
            if ($model->load($this->request->post()) && $model->save()) {
                return $this->redirect(['view', 'id' => $model->id]);
            }
        } else {
            // Chargement des valeurs par défaut pour nouveau formulaire
            $model->loadDefaultValues();
        }

        return $this->render('create', [
            'model' => $model,
        ]);
    }

    /**
     * Met à jour les informations d'un utilisateur existant
     *
     * Permet aux administrateurs de modifier tous les aspects d'un compte
     * utilisateur (profil, paramètres, statut, etc.).
     *
     * @param int $id ID de l'utilisateur à modifier
     * @return string|\yii\web\Response Vue de modification ou redirection après succès
     * @throws NotFoundHttpException Si l'utilisateur n'existe pas
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id);

        if ($this->request->isPost && $model->load($this->request->post()) && $model->save()) {
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('update', [
            'model' => $model,
        ]);
    }

    /**
     * Supprime un compte utilisateur de façon permanente
     *
     * Attention : Cette action supprime définitivement toutes les données
     * associées à l'utilisateur. Une confirmation devrait être implémentée
     * côté interface pour éviter les suppressions accidentelles.
     *
     * @param int $id ID de l'utilisateur à supprimer
     * @return \yii\web\Response Redirection vers la liste après suppression
     * @throws NotFoundHttpException Si l'utilisateur n'existe pas
     */
    public function actionDelete($id)
    {
        $this->findModel($id)->delete();

        return $this->redirect(['index']);
    }

    /**
     * Recherche et valide l'existence d'un utilisateur
     *
     * Méthode utilitaire utilisée par toutes les actions nécessitant
     * l'accès à un utilisateur spécifique. Garantit que l'utilisateur
     * existe avant d'autoriser les opérations.
     *
     * @param int $id ID de l'utilisateur recherché
     * @return User Modèle de l'utilisateur trouvé
     * @throws NotFoundHttpException Si l'utilisateur n'existe pas
     */
    protected function findModel($id)
    {
        if (($model = User::findOne(['id' => $id])) !== null) {
            return $model;
        }

        throw new NotFoundHttpException(Yii::t('app', 'The requested page does not exist.'));
    }
}