<?php

namespace app\controllers;

use Yii;
use yii\web\Controller;

/**
 * Contrôleur de base fournissant les fonctionnalités communes à tous les contrôleurs web
 *
 * Ce contrôleur de base centralise les fonctionnalités partagées par tous les contrôleurs
 * de l'application web, principalement la gestion multilingue automatique.
 *
 * Fonctionnalités fournies :
 * - Application automatique de la langue préférée de l'utilisateur
 * - Endpoint pour changer de langue via formulaire POST
 * - Redirection intelligente après changement de langue
 * - Persistance du choix de langue en session
 *
 * Tous les contrôleurs web de l'application doivent hériter de cette classe
 * pour bénéficier de la gestion multilingue automatique.
 *
 * @package app\controllers
 * @author Votre nom
 * @since 1.0
 */
class BaseController extends Controller
{
    /**
     * Hook exécuté avant chaque action pour appliquer la langue utilisateur
     *
     * Cette méthode s'exécute automatiquement avant chaque action de tous
     * les contrôleurs héritant de BaseController. Elle vérifie si l'utilisateur
     * a une préférence de langue sauvegardée en session et l'applique
     * automatiquement à l'application.
     *
     * Logique d'application :
     * 1. Vérifier si une langue est stockée en session
     * 2. Si oui, l'appliquer à Yii::$app->language
     * 3. Continuer avec l'action demandée
     *
     * Cette approche garantit que chaque page s'affiche dans la langue
     * choisie par l'utilisateur, même après navigation ou rechargement.
     *
     * @param \yii\base\Action $action L'action sur le point d'être exécutée
     * @return bool true pour continuer l'exécution, false pour l'arrêter
     */
    public function beforeAction($action)
    {
        // Application automatique de la langue préférée de l'utilisateur
        if (Yii::$app->session->has('language')) {
            Yii::$app->language = Yii::$app->session->get('language');
        }

        return parent::beforeAction($action);
    }

    /**
     * Action pour changer la langue de l'interface utilisateur
     *
     * Cette action traite les demandes de changement de langue soumises
     * via un formulaire POST (typiquement un sélecteur de langue dans l'interface).
     *
     * Processus de changement :
     * 1. Récupérer la nouvelle langue depuis les données POST
     * 2. Sauvegarder le choix en session pour persistance
     * 3. Appliquer immédiatement la nouvelle langue
     * 4. Rediriger l'utilisateur vers la page précédente
     *
     * La redirection intelligente utilise :
     * - Le referrer HTTP si disponible (page d'origine)
     * - La page d'accueil comme fallback
     *
     * Usage typique : formulaire avec select et bouton submit, ou liens AJAX.
     *
     * @return \yii\web\Response Redirection vers la page précédente ou d'accueil
     */
    public function actionChangeLanguage()
    {
        // Récupération et validation de la nouvelle langue depuis POST
        if (Yii::$app->request->post('language')) {
            $newLanguage = Yii::$app->request->post('language');

            // Sauvegarde permanente du choix utilisateur
            Yii::$app->session->set('language', $newLanguage);

            // Application immédiate pour la suite de la requête
            Yii::$app->language = Yii::$app->session->get('language');
        }

        // Redirection intelligente : retour à la page d'origine ou accueil
        return $this->goBack(Yii::$app->request->referrer ?: Yii::$app->homeUrl);
    }
}