<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "exchange".
 *
 * @property int|null $id
 * @property string $id_coingecko
 * @property string $name
 * @property string|null $logo
 * @property string|null $url
 * @property int|null $trust_score
 *
 * @property WalletCrypto[] $walletsCrypto
 */
class Exchange extends \yii\db\ActiveRecord
{


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'exchange';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['logo', 'url', 'trust_score'], 'default', 'value' => null],
            [['id_coingecko', 'name'], 'required'],
            [['id_coingecko', 'name', 'logo', 'url'], 'string'],
            [['trust_score'], 'integer'],
            [['id_coingecko'], 'unique'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('app', 'ID'),
            'id_coingecko' => Yii::t('app', 'Id Coingecko'),
            'name' => Yii::t('app', 'Name'),
            'logo' => Yii::t('app', 'Logo'),
            'url' => Yii::t('app', 'Url'),
            'trust_score' => Yii::t('app', 'Trust Score'),
        ];
    }

    /**
     * Gets query for [[Wallets]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getWalletsCrypto()
    {
        return $this->hasMany(WalletCrypto::class, ['exchange_id' => 'id']);
    }

}
