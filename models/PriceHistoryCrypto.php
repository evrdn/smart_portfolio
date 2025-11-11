<?php

namespace app\models;

use Yii;
use yii\behaviors\TimestampBehavior;
use yii\db\Expression;

/**
 * This is the model class for table "price_history_crypto".
 *
 * @property int|null $id
 * @property int $cryptocurrency_id
 * @property float $price_usd
 * @property int $price_timestamp
 * @property string|null $created_at
 * @property string|null $updated_at
 *
 * @property Cryptocurrency $cryptocurrency
 */
class PriceHistoryCrypto extends \yii\db\ActiveRecord
{


    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return 'price_history_crypto';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['cryptocurrency_id', 'price_usd', 'price_timestamp'], 'required'],
            [['cryptocurrency_id', 'price_timestamp'], 'integer'],
            [['price_usd'], 'number', 'min' => 0],
            [['created_at', 'updated_at'], 'safe'],
            [['cryptocurrency_id', 'price_timestamp'], 'unique', 'targetAttribute' => ['cryptocurrency_id', 'price_timestamp']],
            [['cryptocurrency_id'], 'exist', 'skipOnError' => true, 'targetClass' => Cryptocurrency::class, 'targetAttribute' => ['cryptocurrency_id' => 'id']],
        ];
    }


    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => Yii::t('app', 'ID'),
            'cryptocurrency_id' => Yii::t('app', 'Cryptocurrency ID'),
            'price_usd' => Yii::t('app', 'Price Usd'),
            'price_timestamp' => Yii::t('app', 'Price Timestamp'),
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
                'value' => new Expression('CURRENT_TIMESTAMP'), // insère la date actuelle au format DATETIME SQL
            ],
        ];
    }

    /**
     * Gets query for [[Cryptocurrency]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getCryptocurrency()
    {
        return $this->hasOne(Cryptocurrency::class, ['id' => 'cryptocurrency_id']);
    }

}
