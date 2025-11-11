<?php

/** @var app\models\User $model */

use yii\helpers\Html;
use yii\widgets\ActiveForm;

$this->title = 'Inscription';
?>

<h1><?= Html::encode($this->title) ?></h1>

<div class="site-signup">

    <?php $form = ActiveForm::begin(); ?>

    <?= $form->field($model, 'username')->textInput(['autofocus' => true]) ?>

    <?= $form->field($model, 'email')->input('email') ?>

    <?= $form->field($model, 'password')->passwordInput() ?>

    <?= $form->field($model, 'risk_profile')->dropDownList([
        1 => 'Défensif',
        2 => 'Neutre',
        3 => 'Agressif',
    ]) ?>

    <div class="form-group">
        <?= Html::submitButton('Créer un compte', ['class' => 'btn btn-primary']) ?>
    </div>

    <?php ActiveForm::end(); ?>

</div>
