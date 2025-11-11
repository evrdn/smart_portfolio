<?php

/** @var yii\web\View $this */

use yii\helpers\Html;

$this->title = Yii::t('app', 'Smart Portfolio Manager');
?>
<div class="site-index">

    <div class="jumbotron text-center bg-transparent mt-5 mb-5">
        <h1 class="display-4">💰 <?= Yii::t('app', 'Smart Portfolio Manager!') ?> 💰</h1>

        <p class="lead"><?= Yii::t('app', 'Welcome to Smart Portfolio Manager, your personal asset management tool of choice.') ?></p>

        <p>
            <?= Html::a(
                Yii::t('app', 'My Crypto Wallet'),
                Yii::$app->user->isGuest ? ['/wallet-crypto/public'] : ['/wallet-crypto/index'],
                ['class' => 'btn btn-lg btn-success']
            ) ?>
        </p>
    </div>

    <div class="body-content">

        <div class="row">
            <div class="col-lg-4 mb-3">
                <h2>💼 <?= Yii::t('app', 'Your wallets in one place') ?></h2>

                <p><?= Yii::t('app', 'Easily manage all your crypto holdings from a single, unified dashboard. Track performance, compare exchanges, and stay on top of your portfolio—wherever your assets are.') ?></p>
            </div>
            <div class="col-lg-4 mb-3">
                <h2>📈 <?= Yii::t('app', 'Dynamic advices and alerts') ?></h2>

                <p><?= Yii::t('app', 'Get real-time recommendations tailored to your strategy. Whether it’s time to buy, hold, or sell, you’ll receive clear, data-driven insights and alerts based on market trends and your own thresholds.') ?></p>
            </div>
            <div class="col-lg-4">
                <h2>🔒 <?= Yii::t('app', 'Privacy and security guaranteed') ?></h2>

                <p><?= Yii::t('app', 'Your data stays yours. We use robust encryption, strict access control, and zero third-party sharing to ensure that your wallet information is private, secure, and under your full control.') ?></p>
            </div>
        </div>

    </div>
</div>
