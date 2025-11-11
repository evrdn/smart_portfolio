<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "cryptocurrency".
 *
 * @property int|null $id
 * @property string $id_coingecko
 * @property string $name
 * @property string $symbol
 * @property string|null $logo
 *
 * @property WalletCrypto[] $walletsCrypto
 */
class Cryptocurrency extends \yii\db\ActiveRecord
{


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'cryptocurrency';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['logo'], 'default', 'value' => null],
            [['id_coingecko', 'name', 'symbol'], 'required'],
            [['id_coingecko', 'name', 'symbol', 'logo'], 'string'],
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
            'symbol' => Yii::t('app', 'Symbol'),
            'logo' => Yii::t('app', 'Logo'),
        ];
    }

    /**
     * Gets query for [[Wallets]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getWalletsCrypto()
    {
        return $this->hasMany(WalletCrypto::class, ['crypto_id' => 'id']);
    }

}
