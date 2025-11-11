<?php

namespace app\models;

use app\components\CryptoDataService;
use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * Modèle ActiveRecord pour la table "wallet_crypto" - Position de cryptomonnaie dans un portefeuille
 *
 * Ce modèle représente une position individuelle de cryptomonnaie détenue par un utilisateur
 * sur une plateforme d'échange spécifique. Il constitue l'entité centrale du système de
 * gestion de portefeuille avec ses calculs automatiques et ses fonctionnalités d'analyse.
 *
 * Caractéristiques principales :
 * - Gestion des positions multi-devises (USD/EUR)
 * - Conversion automatique des prix selon taux de change
 * - Intégration des conseils de trading automatisés
 * - Système d'alertes urgentes pour variations brutales
 * - Horodatage automatique des modifications
 * - Validation des contraintes métier
 *
 * Relations :
 * - Appartient à un utilisateur (User)
 * - Référence une cryptomonnaie (Cryptocurrency)
 * - Associée à une plateforme d'échange (Exchange)
 *
 * Propriétés calculées dynamiquement :
 * - Prix actuel de la cryptomonnaie
 * - Valeur totale de la position
 * - Performance depuis l'achat
 *
 * @property int|null $id Identifiant unique de la position
 * @property int $user_id ID de l'utilisateur propriétaire
 * @property int $crypto_id ID de la cryptomonnaie
 * @property int $exchange_id ID de la plateforme d'échange
 * @property float $amount Quantité détenue de la cryptomonnaie
 * @property float $price_buy_usd Prix d'achat en dollars américains
 * @property float $price_buy_eur Prix d'achat en euros
 * @property string|null $note Note personnelle de l'utilisateur
 * @property string|null $advice Conseil de trading automatisé (BUY/HOLD/SELL)
 * @property string|null $alert_urgent Alerte de variation brutale (BUY/SELL)
 * @property string $created_at Date de création de la position
 * @property string|null $updated_at Date de dernière modification
 *
 * @property Cryptocurrency $crypto Relation vers la cryptomonnaie
 * @property Exchange $exchange Relation vers la plateforme d'échange
 * @property User $user Relation vers l'utilisateur propriétaire
 *
 * @package app\models
 * @author Votre nom
 * @since 1.0
 */
class WalletCrypto extends \yii\db\ActiveRecord
{

    /**
     * Propriétés virtuelles pour enrichissement dynamique des données
     * Ces propriétés sont calculées à l'exécution et ne sont pas stockées en base
     */

    /**
     * Nom de la cryptomonnaie (calculé dynamiquement)
     * @var string|null
     */
    public $cryptoName;

    /**
     * Nom de la plateforme d'échange (calculé dynamiquement)
     * @var string|null
     */
    public $exchangeName;

    /**
     * Prix actuel de la cryptomonnaie (calculé en temps réel)
     * @var float|null
     */
    public $current_price;

    /**
     * Valeur actuelle totale de la position (calculée en temps réel)
     * @var float|null
     */
    public $current_value;

    /**
     * Retourne le nom de la table de base de données
     *
     * @return string Nom de la table "wallet_crypto"
     */
    public static function tableName()
    {
        return 'wallet_crypto';
    }

    /**
     * Définit les règles de validation pour tous les attributs du modèle
     *
     * Ces règles garantissent l'intégrité des données et la cohérence métier :
     * - Validation des types et contraintes numériques
     * - Contrôle des valeurs autorisées pour les énumérations
     * - Vérification de l'existence des entités liées
     * - Contrainte d'unicité pour éviter les doublons
     * - Validation personnalisée des prix d'achat
     *
     * @return array Tableau des règles de validation
     */
    public function rules()
    {
        return [
            // Valeurs par défaut pour les champs optionnels
            [['note', 'advice', 'alert_urgent'], 'default', 'value' => null],
            [['amount'], 'default', 'value' => 0],

            // Champs obligatoires pour définir une position
            [['user_id', 'crypto_id', 'exchange_id'], 'required'],

            // Validation des prix d'achat (non-négatifs)
            [['price_buy_usd', 'price_buy_eur'], 'number', 'min' => 0],
            [['price_buy_usd', 'price_buy_eur'], 'validatePriceBuy'], // Validation personnalisée

            // Types et contraintes numériques
            [['user_id', 'crypto_id', 'exchange_id'], 'integer'],
            [['price_buy_usd', 'price_buy_eur', 'amount'], 'number', 'min' => 0],

            // Champs texte
            [['note', 'advice', 'alert_urgent'], 'string'],

            // Énumérations contrôlées pour les conseils et alertes
            [['advice'], 'in', 'range' => ['BUY', 'HOLD', 'SELL']],
            [['alert_urgent'], 'in', 'range' => ['BUY', 'SELL']],

            // Horodatage (gérés automatiquement)
            [['created_at', 'updated_at'], 'safe'],

            // Contrainte d'unicité : une seule position par (utilisateur, crypto, exchange)
            [['user_id', 'crypto_id', 'exchange_id'], 'unique', 'targetAttribute' => ['user_id', 'crypto_id', 'exchange_id']],

            // Vérification de l'existence des entités liées (intégrité référentielle)
            [['exchange_id'], 'exist', 'skipOnError' => true, 'targetClass' => Exchange::class, 'targetAttribute' => ['exchange_id' => 'id']],
            [['crypto_id'], 'exist', 'skipOnError' => true, 'targetClass' => Cryptocurrency::class, 'targetAttribute' => ['crypto_id' => 'id']],
            [['user_id'], 'exist', 'skipOnError' => true, 'targetClass' => User::class, 'targetAttribute' => ['user_id' => 'id']],
        ];
    }

    /**
     * Définit les libellés traduits pour les attributs du modèle
     *
     * Ces libellés sont utilisés dans les formulaires et messages d'erreur
     * pour fournir une interface utilisateur compréhensible et multilingue.
     *
     * @return array Tableau des libellés traduits
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('app', 'ID'),
            'user_id' => Yii::t('app', 'User ID'),
            'crypto_id' => Yii::t('app', 'Crypto ID'),
            'exchange_id' => Yii::t('app', 'Exchange ID'),
            'amount' => Yii::t('app', 'Amount'),
            'price_buy_usd' => Yii::t('app', 'Price Buy Usd'),
            'price_buy_eur' => Yii::t('app', 'Price Buy Eur'),
            'note' => Yii::t('app', 'Note'),
            'advice' => Yii::t('app', 'Advice'),
            'alert_urgent' => Yii::t('app', 'Alert Urgent'),
            'created_at' => Yii::t('app', 'Created At'),
            'updated_at' => Yii::t('app', 'Updated At'),
        ];
    }

    /**
     * Configure les behaviors automatiques du modèle
     *
     * Le TimestampBehavior gère automatiquement les dates de création
     * et modification en utilisant la fonction SQL CURRENT_TIMESTAMP
     * pour garantir la précision et la cohérence temporelle.
     *
     * @return array Configuration des behaviors
     */
    public function behaviors()
    {
        return [
            [
                'class' => TimestampBehavior::class,
                'createdAtAttribute' => 'created_at',
                'updatedAtAttribute' => 'updated_at',
                'value' => new Expression('CURRENT_TIMESTAMP'), // Utilise l'horloge de la base de données
            ],
        ];
    }

    /**
     * Hook de débogage exécuté avant la validation
     *
     * Cette méthode est utilisée pour le débogage pendant le développement
     * et peut être supprimée en production pour optimiser les performances.
     *
     * @return bool Résultat de la validation parent
     */
    public function beforeValidate()
    {
        Yii::debug(['🧪 beforeValidate attributes' => $this->attributes], __METHOD__);
        return parent::beforeValidate();
    }

    /**
     * Hook exécuté avant chaque sauvegarde pour la conversion automatique des devises
     *
     * Cette méthode implémente la logique métier de conversion automatique entre
     * USD et EUR selon le taux de change en temps réel. Elle garantit que les deux
     * prix sont toujours synchronisés et cohérents.
     *
     * Logique de conversion :
     * 1. Récupération du taux de change USD/EUR actuel
     * 2. Si prix USD renseigné et EUR vide → conversion USD vers EUR
     * 3. Si prix EUR renseigné et USD vide → conversion EUR vers USD
     * 4. Conservation de la précision avec arrondi à 6 décimales
     *
     * @param bool $insert true si création, false si mise à jour
     * @return bool true pour continuer la sauvegarde, false pour l'annuler
     */
    /**
     * Hook exécuté avant chaque sauvegarde pour la conversion automatique des devises
     *
     * Cette méthode implémente la logique métier de conversion automatique entre
     * USD et EUR selon le taux de change en temps réel. Elle garantit que les deux
     * prix sont toujours synchronisés et cohérents.
     *
     * Logique de conversion :
     * 1. Récupération du taux de change USD/EUR actuel
     * 2. Si prix USD renseigné et EUR vide → conversion USD vers EUR
     * 3. Si prix EUR renseigné et USD vide → conversion EUR vers USD
     * 4. Conservation de la précision avec arrondi à 6 décimales
     *
     * @param bool $insert true si création, false si mise à jour
     * @return bool true pour continuer la sauvegarde, false pour l'annuler
     */
    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        // Logs de débogage pour traçabilité (compatibles console + web)
        Yii::debug(['🧪 beforeSave attributes' => $this->attributes], __METHOD__);

        // Debug request seulement si contexte web (pas console)
        if (Yii::$app instanceof \yii\web\Application) {
            Yii::debug(['🧪 TEST_DEBUG post()' => Yii::$app->request->post()], __METHOD__);
        } else {
            Yii::debug(['🧪 TEST_DEBUG' => 'Console context - no POST data'], __METHOD__);
        }

        // Récupération du taux de change USD/EUR avec gestion d'erreur
        [$rate, $source] = (new CryptoDataService())->getUsdToEurRate() ?? [null, null];
        if ($rate !== null) {
            // Conversion USD → EUR si USD renseigné et EUR vide
            if ($this->price_buy_usd !== null && $this->price_buy_usd !== '' && ($this->price_buy_eur === null || $this->price_buy_eur === '')) {
                $this->price_buy_eur = round($this->price_buy_usd * $rate, 6);
                Yii::debug(['🧪TEST_DEBUG price_buy_usd' => $this->price_buy_usd], __METHOD__);
                Yii::debug(['🧪TEST_DEBUG price_buy_eur_converted' => $this->price_buy_eur], __METHOD__);
                Yii::debug(['🧪TEST_DEBUG rate_used' => $rate], __METHOD__);
            }
            // Conversion EUR → USD si EUR renseigné et USD vide
            elseif ($this->price_buy_eur !== null && $this->price_buy_eur !== '' && ($this->price_buy_usd === null || $this->price_buy_usd === '')) {
                $this->price_buy_usd = round($this->price_buy_eur / $rate, 6);
            }
        }

        Yii::debug(['🧪TEST_DEBUG final_price_buy_eur' => $this->price_buy_eur], __METHOD__);

        return true;
    }

    /**
     * Validateur personnalisé pour les prix d'achat
     *
     * Cette méthode implémente la règle métier exigeant qu'au moins un prix
     * d'achat (USD ou EUR) soit renseigné. Elle empêche la création de positions
     * sans référence de prix, ce qui rendrait impossible le calcul de performance.
     *
     * @param string $attribute Nom de l'attribut validé
     * @param array $params Paramètres de validation (non utilisés)
     * @return void
     */
    public function validatePriceBuy($attribute, $params)
    {
        if (empty($this->price_buy_usd) && empty($this->price_buy_eur)) {
            $this->addError('price_buy_usd', Yii::t('app', 'You must enter either a price in USD or EUR.'));
        }
    }

    /**
     * Définit la relation avec la cryptomonnaie
     *
     * Cette relation permet d'accéder aux informations de la cryptomonnaie
     * (nom, symbole, logo, etc.) associée à cette position.
     *
     * @return \yii\db\ActiveQuery Query de relation vers Cryptocurrency
     */
    public function getCrypto()
    {
        return $this->hasOne(Cryptocurrency::class, ['id' => 'crypto_id']);
    }

    /**
     * Définit la relation avec la plateforme d'échange
     *
     * Cette relation permet d'accéder aux informations de l'exchange
     * (nom, logo, URL, score de confiance) où la position est détenue.
     *
     * @return \yii\db\ActiveQuery Query de relation vers Exchange
     */
    public function getExchange()
    {
        return $this->hasOne(Exchange::class, ['id' => 'exchange_id']);
    }

    /**
     * Définit la relation avec l'utilisateur propriétaire
     *
     * Cette relation permet d'accéder aux informations du propriétaire
     * de la position (profil de risque, préférences, etc.).
     *
     * @return \yii\db\ActiveQuery Query de relation vers User
     */
    public function getUser()
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }

}