<?php

/* @var $this yii\web\View */
/* @var $initialView string */

use backend\assets\ReportAsset;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Reports';

$bundle = ReportAsset::resolve();
$baseUrl = rtrim(Url::base(true), '/');
$apiBase = $baseUrl;
?>

<style>
  #report-root {
    min-height: calc(100vh - 200px);
  }

  #report-bootstrap-error {
    margin: 24px;
    padding: 20px 24px;
    border: 1px solid #f5c2c7;
    border-radius: 8px;
    background: #f8d7da;
    color: #842029;
    font-family: monospace;
    line-height: 1.5;
  }
</style>

<div
  id="report-root"
  data-initial-view="<?= Html::encode($initialView) ?>"
  data-api-base="<?= Html::encode($apiBase) ?>"
  data-base-url="<?= Html::encode($baseUrl) ?>"
  data-csrf="<?= Html::encode(Yii::$app->request->csrfToken) ?>"
></div>

<?php if ($bundle['available']): ?>
  <?php foreach ($bundle['css'] as $cssUrl): ?>
    <?= Html::cssFile($cssUrl) ?>
  <?php endforeach; ?>
  <?= Html::jsFile($bundle['js'], ['type' => 'module']) ?>
<?php else: ?>
  <div id="report-bootstrap-error">
    <strong>Report SPA bundle not found.</strong><br>
    Build the React app and deploy it before opening this page:
    <pre style="margin-top:8px;background:#fff;padding:10px;border-radius:6px;">cd D:/xampp_8_1_25/htdocs/soyara_report_app
npm install
npm run build
npm run deploy</pre>
    The deploy script copies <code>dist/*</code> into
    <code>D:/xampp_8_1_25/htdocs/app_soyara/report-app/</code> and creates
    <code>report-app/.vite/manifest.json</code>, which this page reads to load
    the right hashed asset filenames.
  </div>
<?php endif; ?>
