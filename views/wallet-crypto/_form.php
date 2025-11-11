<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;

/** @var yii\web\View $this */
/** @var app\models\WalletCrypto $model */
/** @var yii\widgets\ActiveForm $form */
/** @var $cryptos array */
/** @var $exchanges array */
?>

<div class="wallet-crypto-form">

    <?php $form = ActiveForm::begin(); ?>

    <?= $form->errorSummary($model) ?>

    <?= $form->field($model, 'crypto_id')->dropDownList(
        $cryptos,
        ['prompt' => Yii::t('app', 'Select a cryptocurrency')]
    ) ?>

    <?= $form->field($model, 'exchange_id')->dropDownList(
        $exchanges,
        ['prompt' => Yii::t('app', 'Select a platform')]
    ) ?>

    <?= $form->field($model, 'amount')->textInput() ?>

    <?= $form->field($model, 'price_buy_usd')->textInput()->hint(Yii::t('app', 'Enter either USD or EUR price.')) ?>

    <?= $form->field($model, 'price_buy_eur')->textInput()->hint(Yii::t('app', 'Enter either USD or EUR price.')) ?>

    <?= $form->field($model, 'note')->textarea(['rows' => 6]) ?>

    <div class="form-group">
        <?= Html::submitButton(Yii::t('app', 'Save'), ['class' => 'btn btn-success']) ?>
    </div>

    <?php ActiveForm::end(); ?>

</div>
