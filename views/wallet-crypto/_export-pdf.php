<?php

use yii\grid\GridView;
use yii\helpers\Html;

/* @var $dataProvider yii\data\ActiveDataProvider */

echo GridView::widget([
    'dataProvider' => $dataProvider,
    'summary' => false,
    'columns' => [
        ['class' => 'yii\grid\SerialColumn'],
        [
            'attribute' => 'cryptoName',
            'label' => Yii::t('app', 'Cryptocurrency'),
            'value' => 'crypto.name',
        ],
        [
            'attribute' => 'exchangeName',
            'label' => Yii::t('app', 'Exchange'),
            'value' => 'exchange.name',
        ],
        'amount',
        'price_buy_usd',
        'price_buy_eur',
        'amount',
        'note',
        'advice',
        'alert_urgent',
        'created_at',
        'updated_at',
    ],
]);
