<?php

namespace app\models;

use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;
use yii\web\IdentityInterface;

/**
 * This is the model class for table "user".
 *
 * @property int|null $id
 * @property string $username
 * @property string $email
 * @property string $password_hash
 * @property int $risk_profile
 * @property string $created_at
 * @property string|null $updated_at
 *
 * @property WalletCrypto[] $walletsCrypto
 */
class User extends \yii\db\ActiveRecord implements IdentityInterface
{
    public $password; // champ virtuel pour le mot de passe en clair

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'user';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['username', 'email'], 'required'],
            [['password'], 'required', 'on' => 'create'], // mot de passe requis uniquement à la création
            [['username', 'email', 'password_hash', 'password'], 'string'],
            [['password'], 'string', 'min' => 3],
            [['created_at', 'updated_at'], 'safe'],
            [['email'], 'unique'],
            [['username'], 'unique'],
            [['risk_profile'], 'integer'],
            [['risk_profile'], 'default', 'value' => 1],
            [['risk_profile'], 'in', 'range' => [1, 2, 3]],
        ];
    }


    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('app', 'ID'),
            'username' => Yii::t('app', 'Username'),
            'email' => Yii::t('app', 'Email'),
            'password_hash' => Yii::t('app', 'Password Hash'),
            'password' => Yii::t('app', 'Password'),
            'risk_profile' => Yii::t('app', 'Risk Profile'),
            'created_at' => Yii::t('app', 'Created At'),
            'updated_at' => Yii::t('app', 'Updated At'),
        ];
    }

    public function behaviors()
    {
        return [
            [
                'class' => TimestampBehavior::class,
                'createdAtAttribute' => 'created_at',
                'updatedAtAttribute' => 'updated_at',
                'value' => new Expression('CURRENT_TIMESTAMP'),
            ],
        ];
    }

    public function getWalletsCrypto()
    {
        return $this->hasMany(WalletCrypto::class, ['user_id' => 'id']);
    }

    public function getRiskProfileLabel(): string
    {
        $labels = [
            1 => 'defensif',
            2 => 'neutre',
            3 => 'agressif',
        ];

        return $labels[$this->risk_profile] ?? 'defensif';
    }

    public static function findIdentity($id)
    {
        return static::findOne($id);
    }

    public static function findIdentityByAccessToken($token, $type = null)
    {
        return null;
    }

    public static function findByUsername($username)
    {
        return static::findOne(['username' => $username]);
    }

    public function getId()
    {
        return $this->id;
    }

    public function getAuthKey()
    {
        return null;
    }

    public function validateAuthKey($authKey)
    {
        return true;
    }

    public function validatePassword($password)
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        if (!empty($this->password)) {
            $this->password_hash = Yii::$app->security->generatePasswordHash($this->password);
        }

        return true;
    }

}
