<?php

namespace app\models;

use Yii;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use app\models\WalletCrypto;

/**
 * WalletCryptoSearch represents the model behind the search form of `app\models\WalletCrypto`.
 */
class WalletCryptoSearch extends WalletCrypto
{
    /* your calculated attributes */
    public $cryptoName;
    public $exchangeName;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['id', 'user_id', 'crypto_id', 'exchange_id'], 'integer'],
            [['amount', 'price_buy_usd', 'price_buy_eur'], 'number'],
            [['note', 'advice', 'alert_urgent', 'created_at', 'updated_at'], 'safe'],
            [['cryptoName', 'exchangeName'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function scenarios()
    {
        // bypass scenarios() implementation in the parent class
        return Model::scenarios();
    }

    /**
     * Creates data provider instance with search query applied
     *
     * @param array $params
     * @param string|null $formName Form name to be used into `->load()` method.
     *
     * @return ActiveDataProvider
     */
    public function search($params, $formName = null)
    {
        $query = WalletCrypto::find()->where(['user_id' => Yii::$app->user->id]);
        $query->joinWith(['crypto', 'exchange']); // important pour le tri et le filtrage

        // add conditions that should always apply here

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
        ]);

        // Tri sur l’attribut calculé "cryptoName"
        $dataProvider->sort->attributes['cryptoName'] = [
            'asc' => ['cryptocurrency.name' => SORT_ASC],
            'desc' => ['cryptocurrency.name' => SORT_DESC],
        ];

        // Tri sur l’attribut calculé "exchangeName"
        $dataProvider->sort->attributes['exchangeName'] = [
            'asc' => ['exchange.name' => SORT_ASC],
            'desc' => ['exchange.name' => SORT_DESC],
        ];

        $this->load($params, $formName);

        if (!$this->validate()) {
            // uncomment the following line if you do not want to return any records when validation fails
            // $query->where('0=1');
            return $dataProvider;
        }

        // grid filtering conditions
        $query->andFilterWhere([
            'id' => $this->id,
            'user_id' => $this->user_id,
            'crypto_id' => $this->crypto_id,
            'exchange_id' => $this->exchange_id,
            'amount' => $this->amount,
            'price_buy_usd' => $this->price_buy_usd,
            'price_buy_eur' => $this->price_buy_eur,
        ]);

        $query->andFilterWhere(['like', 'note', $this->note])
            ->andFilterWhere(['like', 'advice', $this->advice])
            ->andFilterWhere(['like', 'alert_urgent', $this->alert_urgent]);

        // Filtrage sur le champ calculé "cryptoName"
        $query->andFilterWhere(['like', 'cryptocurrency.name', $this->cryptoName]);
        // Filtrage sur le champ calculé "exchangeName"
        $query->andFilterWhere(['like', 'exchange.name', $this->exchangeName]);

        $query->andFilterWhere(['like', 'created_at', $this->created_at]);
        $query->andFilterWhere(['like', 'updated_at', $this->updated_at]);

        return $dataProvider;
    }
}
