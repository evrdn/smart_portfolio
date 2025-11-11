<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/** @var yii\web\View $this */
/** @var app\models\WalletCryptoSearch $model */
/** @var yii\widgets\ActiveForm $form */
?>

<div class="wallet-crypto-search">

    <?php $form = ActiveForm::begin([
        'action' => ['index'],
        'method' => 'get',
        'options' => [
            'data-pjax' => 1
        ],
    ]); ?>

    <?= $form->field($model, 'id') ?>

    <?= $form->field($model, 'user_id') ?>

    <?= $form->field($model, 'crypto_id') ?>

    <?= $form->field($model, 'exchange_id') ?>

    <?= $form->field($model, 'amount') ?>

    <?php // echo $form->field($model, 'price_buy_usd') ?>

    <?php // echo $form->field($model, 'price_buy_eur') ?>

    <?php // echo $form->field($model, 'note') ?>

    <?php // echo $form->field($model, 'advice') ?>

    <?php // echo $form->field($model, 'alert_urgent') ?>

    <?php // echo $form->field($model, 'created_at') ?>

    <?php // echo $form->field($model, 'updated_at') ?>

    <div class="form-group">
        <?= Html::submitButton(Yii::t('app', 'Search'), ['class' => 'btn btn-primary']) ?>
        <?= Html::resetButton(Yii::t('app', 'Reset'), ['class' => 'btn btn-outline-secondary']) ?>
    </div>

    <?php ActiveForm::end(); ?>

</div>
