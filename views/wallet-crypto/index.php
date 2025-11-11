<?php

use app\models\WalletCrypto;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\grid\ActionColumn;
use yii\grid\GridView;
use yii\widgets\ActiveForm;
use yii\widgets\Pjax;

/** @var yii\web\View $this */
/** @var app\models\WalletCryptoSearch $searchModel */
/** @var yii\data\ActiveDataProvider $dataProvider */
/** @var string $currency */
/** @var float $rate */
/** @var string $source */
/** @var float $totalValue */
/** @var array $individualPrices */
/** @var array $individualValues */
/** @var array $priceTendencies */

$this->title = Yii::t('app', 'Wallet Cryptos');
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="wallet-crypto-index">

    <h1><?= Html::encode($this->title) ?></h1>

    <p>
        <?= Html::a(Yii::t('app', 'Create Wallet Crypto'), ['create'], ['class' => 'btn btn-success']) ?>
    </p>

    <?php Pjax::begin(); ?>
    <?php // echo $this->render('_search', ['model' => $searchModel]); ?>

    <?= Html::a(
        Yii::t('app', 'Export as PDF'),
        ['wallet-crypto/export-pdf'],
        [
            'class' => 'btn btn-danger',
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
            'data-pjax' => '0' // <-- ceci est crucial
        ]
    ) ?>

    <p>
        <?php if ($currency === 'eur'): ?>
            <?= "Taux actuel USD → EUR pour les conversions sur cette page : {$rate} " ?>
            <?php if ($source !== 'api'): ?>
                <span class="text-muted">(approx. via <?= $source ?>)</span>
            <?php endif; ?>
        <?php endif; ?>
    </p>

    <h4>
        <?= Yii::t('app', 'Total Portfolio Value') ?>:
        <?= Yii::$app->formatter->asCurrency($totalValue, strtoupper($currency)) ?>
    </h4>

    <?php
    /** @var string $currency */

    $form = ActiveForm::begin([
        'method' => 'get',
        'action' => Url::to(['wallet-crypto/index']),
        'options' => ['class' => 'form-inline', 'style' => 'margin-bottom: 20px;'],
    ]);

    echo Html::dropDownList('currency', $currency, [
        'usd' => 'USD',
        'eur' => 'EUR',
    ], ['class' => 'form-control', 'id' => 'currency-select', 'prompt' => 'Select a currency']);

    echo Html::submitButton('Change', ['class' => 'btn btn-secondary ml-2', 'id' => 'submit-button']);

    ActiveForm::end();
    ?>

    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'filterModel' => $searchModel,
        'tableOptions' => ['class' => 'table table-striped table-bordered centered-grid'],
        'columns' => [
            ['class' => 'yii\grid\SerialColumn'],

//            'id',
//            'user_id',
//            'crypto_id',
//            'exchange_id',
            [
//                'attribute' => 'crypto_id',
                'attribute' => 'cryptoName',
                'value' => 'crypto.name',
                'label' => 'Cryptocurrency',
                'contentOptions' => ['class' => 'text-left'],
            ],
            [
                'attribute' => 'exchangeName',
                'value' => 'exchange.name',
                'label' => 'Exchange',
                'contentOptions' => ['class' => 'text-left'],
            ],
            'amount',
            [
                'label' => Yii::t('app', 'Current Price'),
                'attribute' => 'current_price', // nécessaire pour le tri
                'format' => 'raw',
                'value' => function ($model) use ($priceTendencies, $currency) {
                    $price = $model->current_price ?? null;
                    if ($price === null) {
                        return '<span class="text-muted">N/A</span>';
                    }

                    $tendency = $priceTendencies[$model->id] ?? null;

                    $class = match ($tendency) {
                        true => 'text-success',
                        false => 'text-danger',
                        default => 'text-secondary',
                    };

                    return Html::tag('span', Yii::$app->formatter->asCurrency($price, strtoupper($currency)), ['class' => $class]);
                },
                'filter' => false, // à activer éventuellement plus tard si utile
            ],
            [
                'label' => Yii::t('app', 'Current Value'),
                'attribute' => 'current_value', // nécessaire pour le tri
                'format' => 'raw',
                'value' => function ($model) use ($priceTendencies, $currency) {
                    $value = $model->current_value ?? null;
                    if ($value === null) {
                        return '<span class="text-muted">N/A</span>';
                    }

                    $tendency = $priceTendencies[$model->id] ?? null;

                    $class = match ($tendency) {
                        true => 'text-success',
                        false => 'text-danger',
                        default => 'text-secondary',
                    };

                    return Html::tag('span', Yii::$app->formatter->asCurrency($value, strtoupper($currency)), ['class' => $class]);
                },
                'filter' => false, // à activer éventuellement plus tard si utile
            ],
            'price_buy_usd',
            'price_buy_eur',
//          'note:ntext',
            [
                'attribute' => 'note',
                'format' => 'ntext',
                'value' => function ($model) {
                    return $model->note ?: '—';
                },
            ],
//            'advice:ntext',
            [
                'attribute' => 'advice',
                'format' => 'ntext',
                'value' => function ($model) {
                    return $model->advice ?: '—';
                },
            ],
//            'alert_urgent:ntext',
            [
                'attribute' => 'alert_urgent',
                'format' => 'text',
                'value' => function ($model) {
                    return $model->alert_urgent ?: '—';
                },
                'contentOptions' => function ($model) {
                    return $model->alert_urgent !== null
//                        ? ['style' => 'background-color: #ffcccc']  // rouge clair par exemple
//                        ? ['style' => 'background-color: red']
                        ? ['class' => 'cell-alert']
                        : [];
                },
            ],
            [
                'attribute' => 'created_at',
                'format' => ['datetime', Yii::$app->language === 'fr' ? 'php:d/m/Y H:i' : 'php:Y-m-d H:i'],
            ],
            [
                'attribute' => 'updated_at',
                'format' => ['datetime', Yii::$app->language === 'fr' ? 'php:d/m/Y H:i' : 'php:Y-m-d H:i'],
            ],
            [
                'class' => ActionColumn::className(),
                'urlCreator' => function ($action, WalletCrypto $model, $key, $index, $column) {
                    return Url::toRoute([$action, 'id' => $model->id]);
                }
            ],
        ],
        'pager' => [
            'class' => \yii\widgets\LinkPager::class,
            'options' => ['class' => 'pagination justify-content-center'],
            'linkOptions' => ['class' => 'page-link'],
            'pageCssClass' => 'page-item',
            'disabledListItemSubTagOptions' => ['tag' => 'a', 'class' => 'page-link'],
            'prevPageCssClass' => 'page-item',
            'nextPageCssClass' => 'page-item',
            'firstPageCssClass' => 'page-item',
            'lastPageCssClass' => 'page-item',
            'activePageCssClass' => 'active',
            'firstPageLabel' => '<<',
            'lastPageLabel' => '>>',
        ],
    ]); ?>

    <?php Pjax::end(); ?>

</div>

<?php
$this->registerJsFile('@web/js/currency-select.js', ['depends' => [\yii\web\JqueryAsset::class]]);
