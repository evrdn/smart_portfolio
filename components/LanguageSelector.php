<?php

namespace app\components;

use Yii;
use yii\base\Behavior;
use yii\web\Application;

/**
 * Behavior de sélection et persistance de langue pour l'application
 *
 * Ce behavior automatise la gestion multilingue de l'application en :
 * - Détectant la langue préférée de l'utilisateur (session, paramètre URL ou défaut)
 * - Appliquant automatiquement la langue à chaque requête
 * - Persistant le choix de langue en session
 * - Validant la langue contre une liste de langues supportées
 *
 * Logique de priorité pour la sélection de langue :
 * 1. Langue stockée en session (choix utilisateur persisté)
 * 2. Paramètre 'language' dans l'URL (?language=fr)
 * 3. Langue par défaut de l'application
 *
 * Usage : Attacher ce behavior à l'application dans la configuration
 *
 * @package app\components
 * @author Votre nom
 * @since 1.0
 */
class LanguageSelector extends Behavior
{
    /**
     * Liste des langues supportées par l'application
     *
     * Codes ISO 639-1 des langues disponibles. Seules ces langues
     * seront acceptées lors de la sélection automatique.
     *
     * @var array Tableau des codes de langue (ex: ['en', 'fr', 'de'])
     */
    public $languages = ['en', 'fr'];

    /**
     * Définit les événements auxquels ce behavior réagit
     *
     * Configure le behavior pour s'exécuter automatiquement avant
     * chaque requête HTTP pour appliquer la langue appropriée.
     *
     * @return array Tableau associatif [événement => méthode]
     */
    public function events()
    {
        return [
            Application::EVENT_BEFORE_REQUEST => 'handleLanguage',
        ];
    }

    /**
     * Gère la sélection et l'application de la langue pour la requête courante
     *
     * Cette méthode implémente la logique de sélection de langue selon
     * l'ordre de priorité suivant :
     * 1. Langue en session (préférence utilisateur sauvegardée)
     * 2. Paramètre 'language' dans l'URL (changement ponctuel)
     * 3. Langue par défaut de l'application (fallback)
     *
     * La langue sélectionnée est validée contre la liste des langues
     * supportées avant d'être appliquée et sauvegardée en session.
     *
     * @return void
     */
    public function handleLanguage()
    {
        $session = Yii::$app->session;

        // 1. Priorité à la langue stockée en session (préférence utilisateur persistée)
        $language = $session->get('language');

        // 2. Si pas de langue en session, vérifier les autres sources
        if (empty($language)) {
            // Paramètre URL 'language' ou langue par défaut de l'app comme fallback
            $language = Yii::$app->request->get('language', Yii::$app->language);
        }

        // 3. Validation et application de la langue
        if (in_array($language, $this->languages)) {
            // Langue valide : application globale et sauvegarde en session
            Yii::$app->language = $language;
            $session->set('language', $language);
        }
        // Si langue invalide, on ne fait rien (garde la langue par défaut de l'app)
    }
}