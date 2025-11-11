<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var app\models\WalletCrypto $model */
/** @var array $cryptos */
/** @var array $exchanges */

$this->title = Yii::t('app', 'Update Wallet Crypto: {name}', [
    'name' => $model->id,
]);
$this->params['breadcrumbs'][] = ['label' => Yii::t('app', 'Wallet Cryptos'), 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => $model->id, 'url' => ['view', 'id' => $model->id]];
$this->params['breadcrumbs'][] = Yii::t('app', 'Update');
?>
<div class="wallet-crypto-update">

    <h1><?= Html::encode($this->title) ?></h1>

    <?= $this->render('_form', [
        'model' => $model,
        'cryptos' => $cryptos,
        'exchanges' => $exchanges,
    ]) ?>

</div>
