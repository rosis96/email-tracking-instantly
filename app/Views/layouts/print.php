<!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Report') ?> · RevCadence</title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<style>body{background:#fff}.print-page .card{margin-bottom:12px}.print-page h1{margin-bottom:4px}</style>
</head>
<body>
<div class="print-page">
  <div class="no-print row between mb-16"><a class="btn" href="javascript:history.back()"><?= icon('chevron-left') ?>Back</a><button class="btn primary" type="button" onclick="window.print()"><?= icon('printer') ?>Print</button></div>
  <?= $content ?>
  <p class="muted small mt-24">Generated <?= e(fmt_dt(gmdate('Y-m-d H:i:s'))) ?> by RevCadence Campaign OS. Estimates are not guarantees. Rates are weighted (Σ numerators ÷ Σ denominators).</p>
</div>
</body>
</html>
