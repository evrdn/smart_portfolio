<?php
use yii\helpers\Html;

$this->title = Yii::t('app', 'Discover Your Crypto Wallet');
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="wallet-crypto-public">
    <h1><?= Html::encode($this->title) ?></h1>

    <p>
        <?= Yii::t('app', 'Manage your cryptocurrencies, track your assets in real-time, and receive personalized advice.') ?>
    </p>

    <p>
        <?= Yii::t('app', 'Create an account or log in to get started!') ?>
    </p>

    <p>
        <?= Html::a(Yii::t('app', 'Create an account'), ['/site/signup'], ['class' => 'btn btn-success']) ?>
        <?= Html::a(Yii::t('app', 'Log in'), ['/site/login'], ['class' => 'btn btn-primary']) ?>
    </p>
</div>
