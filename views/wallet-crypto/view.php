<?php

use yii\helpers\Html;
use yii\widgets\DetailView;

/** @var yii\web\View $this */
/** @var app\models\WalletCrypto $model */

$this->title = $model->id;
$this->params['breadcrumbs'][] = ['label' => Yii::t('app', 'Wallet Cryptos'), 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
\yii\web\YiiAsset::register($this);
?>
<div class="wallet-crypto-view">

    <h1><?= Html::encode($this->title) ?></h1>

    <p>
        <?= Html::a(Yii::t('app', 'Update'), ['update', 'id' => $model->id], ['class' => 'btn btn-primary']) ?>
        <?= Html::a(Yii::t('app', 'Delete'), ['delete', 'id' => $model->id], [
            'class' => 'btn btn-danger',
            'data' => [
                'confirm' => Yii::t('app', 'Are you sure you want to delete this item?'),
                'method' => 'post',
            ],
        ]) ?>
    </p>

    <?= DetailView::widget([
        'model' => $model,
        'attributes' => [
            'id',
//            'user_id',
//            'crypto_id',
//            'exchange_id',
            [
                'label' => 'Cryptocurrency',
                'value' => function($model) {
                    return $model->crypto ? $model->crypto->name : null;
                },
            ],
            [
                'label' => 'Exchange',
                'value' => function($model) {
                    return $model->exchange ? $model->exchange->name : null;
                },
            ],
            'amount',
            'price_buy_usd',
            'price_buy_eur',
            'note:ntext',
            'advice:ntext',
            'alert_urgent:ntext',
            'created_at',
            'updated_at',
        ],
    ]) ?>

</div>
