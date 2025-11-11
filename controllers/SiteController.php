<?php

namespace app\controllers;

use Yii;
use yii\filters\AccessControl;
use yii\web\Controller;
use yii\web\Response;
use yii\filters\VerbFilter;
use app\models\LoginForm;
use app\models\ContactForm;

/**
 * Contrôleur principal pour les pages publiques et l'authentification
 *
 * Ce contrôleur gère toutes les pages accessibles au public ainsi que
 * les fonctionnalités d'authentification (connexion, inscription, déconnexion).
 * Il constitue le point d'entrée principal de l'application.
 *
 * Pages et fonctionnalités :
 * - Page d'accueil et pages informatives (à propos, contact)
 * - Système d'authentification complet (login/logout/signup)
 * - Gestion d'erreurs et captcha
 * - Formulaire de contact avec envoi d'email
 *
 * Sécurité :
 * - Contrôle d'accès minimal (logout pour connectés uniquement)
 * - Protection CSRF pour la déconnexion
 * - Captcha pour éviter le spam sur le formulaire de contact
 * - Validation côté serveur pour tous les formulaires
 *
 * @package app\controllers
 * @author Votre nom
 * @since 1.0
 */
class SiteController extends BaseController
{
    /**
     * Configuration des règles d'accès et filtres de sécurité
     *
     * Configuration minimale car la plupart des actions sont publiques :
     * - Déconnexion réservée aux utilisateurs connectés
     * - Protection POST pour la déconnexion (sécurité)
     *
     * @return array Configuration des behaviors Yii2
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'only' => ['logout'],
                'rules' => [
                    [
                        'actions' => ['logout'],
                        'allow' => true,
                        'roles' => ['@'], // Déconnexion pour utilisateurs connectés uniquement
                    ],
                ],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'logout' => ['post'], // Protection CSRF pour déconnexion
                ],
            ],
        ];
    }

    /**
     * Configuration des actions automatiques du framework
     *
     * Définit les actions gérées automatiquement par Yii2 :
     * - Gestion centralisée des erreurs HTTP
     * - Génération de captcha avec configuration de test
     *
     * @return array Configuration des actions automatiques
     */
    public function actions()
    {
        return [
            'error' => [
                'class' => 'yii\web\ErrorAction', // Gestion centralisée des erreurs
            ],
            'captcha' => [
                'class' => 'yii\captcha\CaptchaAction',
                'fixedVerifyCode' => YII_ENV_TEST ? 'testme' : null, // Code fixe pour tests
            ],
        ];
    }

    /**
     * Page d'accueil de l'application
     *
     * Affiche la page d'accueil avec présentation de l'application,
     * fonctionnalités principales et liens de navigation.
     *
     * @return string Vue de la page d'accueil
     */
    public function actionIndex()
    {
        return $this->render('index');
    }

    /**
     * Gère l'authentification des utilisateurs
     *
     * Cette action traite à la fois l'affichage du formulaire de connexion
     * et le processus d'authentification :
     *
     * Logique de connexion :
     * 1. Redirection si déjà connecté
     * 2. Traitement du formulaire soumis
     * 3. Authentification via LoginForm
     * 4. Redirection vers page précédente ou accueil
     * 5. Réaffichage du formulaire en cas d'erreur
     *
     * @return Response|string Redirection si succès ou vue du formulaire
     */
    public function actionLogin()
    {
        // Redirection si utilisateur déjà connecté
        if (!Yii::$app->user->isGuest) {
            return $this->goHome();
        }

        $model = new LoginForm();
        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            // Succès : retour à la page précédente ou accueil
            return $this->goBack();
        }

        // Échec : effacer le mot de passe et réafficher le formulaire
        $model->password = '';
        return $this->render('login', [
            'model' => $model,
        ]);
    }

    /**
     * Déconnecte l'utilisateur courant
     *
     * Action sécurisée (POST uniquement) qui termine la session utilisateur
     * et redirige vers la page d'accueil.
     *
     * @return Response Redirection vers la page d'accueil
     */
    public function actionLogout()
    {
        Yii::$app->user->logout();

        return $this->goHome();
    }

    /**
     * Affiche et traite le formulaire de contact
     *
     * Permet aux visiteurs d'envoyer un message aux administrateurs.
     * Inclut une protection anti-spam via captcha et validation serveur.
     *
     * Processus de contact :
     * 1. Affichage du formulaire vide (GET)
     * 2. Validation des données soumises (POST)
     * 3. Envoi de l'email aux administrateurs
     * 4. Message de confirmation et rechargement
     *
     * @return Response|string Rechargement après succès ou vue du formulaire
     */
    public function actionContact()
    {
        $model = new ContactForm();
        if ($model->load(Yii::$app->request->post()) && $model->contact(Yii::$app->params['adminEmail'])) {
            // Succès : message flash et rechargement pour éviter double soumission
            Yii::$app->session->setFlash('contactFormSubmitted');

            return $this->refresh();
        }
        return $this->render('contact', [
            'model' => $model,
        ]);
    }

    /**
     * Page informative "À propos"
     *
     * Affiche des informations sur l'application, l'équipe,
     * la mission et les fonctionnalités.
     *
     * @return string Vue de la page "À propos"
     */
    public function actionAbout()
    {
        return $this->render('about');
    }

    /**
     * Inscription de nouveaux utilisateurs (accès public)
     *
     * Cette action permet l'auto-inscription des nouveaux utilisateurs
     * avec validation automatique et redirection vers la connexion.
     *
     * Processus d'inscription :
     * 1. Création d'un modèle User avec scénario 'create'
     * 2. Validation des données saisies
     * 3. Sauvegarde du nouveau compte
     * 4. Message de succès et redirection vers login
     *
     * Différence avec UserController::create() : cette action est publique
     * et utilise potentiellement des règles de validation différentes.
     *
     * @return string|\yii\web\Response Vue d'inscription ou redirection après succès
     */
    public function actionSignup()
    {
        // Utilisation du scénario 'create' pour validation inscription publique
        $model = new \app\models\User(['scenario' => 'create']);

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            // Succès : message de confirmation et redirection vers connexion
            Yii::$app->session->setFlash('success', 'Votre compte a été créé. Vous pouvez maintenant vous connecter.');
            return $this->redirect(['login']);
        }

        return $this->render('signup', [
            'model' => $model,
        ]);
    }

}
