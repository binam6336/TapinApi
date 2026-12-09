<?php
use Tapin\ReportRows;
require_once resource_path('views/financial/format.php');
?>
@extends('layouts.dashboard', ['section' => 'financial', 'title' => 'گزارش‌گیری مالی'])
@push('head')
<link rel="stylesheet" href="{{ asset('finance/style.css') }}?v=2">
<script src="{{ asset('finance/filter.js') }}" defer></script>
<script src="{{ asset('finance/upload.js') }}" defer></script>
@endpush
@section('content')
<header class="hero service-hero financial-hero">
  <div class="hero-copy"><p class="eyebrow">گزارش‌گیری مالی</p><h1>مغایرت‌گیری کیف پول تاپین</h1></div>
  <div class="hero-mark" aria-hidden="true">@include('partials.icon', ['icon' => 'financial'])</div>
</header>
<div class="financial">
  <form method="post" action="<?= e(route('financial.index')) ?>" enctype="multipart/form-data" class="panel" id="reconciliation-form" data-upload="<?= e(route('financial.upload')) ?>" data-process="<?= e(route('financial.process')) ?>">
    <?= csrf_field() ?>
    <div class="grid uploads">
      <label>گزارش سفارشات<input name="orders" type="file" accept=".xls,.xlsx" required></label>
      <label>گزارش شارژ پنل<input name="charges" type="file" accept=".xls,.xlsx" required></label>
    </div>
    <p class="hint">فرمت XLS یا XLSX، حداکثر ۱۵۰ مگابایت برای هر فایل</p>
    <div class="grid">
      <?php foreach ($manualLabels as $key => $label): ?>
        <label><?= h($label) ?> <small>ریال</small>
          <input name="<?= h($key) ?>" inputmode="numeric" dir="ltr" value="<?= h($manual[$key]) ?>">
        </label>
      <?php endforeach; ?>
    </div>
    <button type="submit" class="primary">محاسبه</button>
    <p id="upload-status" role="status" hidden></p>
    <progress id="upload-progress" max="1" value="0" aria-label="پیشرفت آپلود" hidden></progress>
    <p id="upload-error" class="alert" role="alert" hidden></p>
  </form>

  <div id="reconciliation-result">
  <?php if ($error !== null): ?><p role="alert" class="alert"><?= h($error) ?></p><?php endif; ?>
  <?php if ($result !== null):
      $totals = $result['totals'];
      $skippedCount = $result['skippedCount'] ?? count($result['skipped']);
  ?>
    <section class="balance" aria-labelledby="balance-label">
      <h2 id="balance-label">ماندهٔ محاسبه‌شدهٔ کیف پول</h2>
      <?php if ($result['balance'] === null): ?>
        <p>مانده قابل محاسبه نیست. خطاهای داده را در پایین صفحه بررسی کنید.</p>
      <?php else: ?>
        <strong><bdi><?= h(rial($result['balance'])) ?></bdi></strong>
      <?php endif; ?>
    </section>
    <section class="panel">
      <h2><?= $result['errors'] === [] ? 'خلاصه مالی' : 'خلاصهٔ ردیف‌های قابل محاسبه' ?></h2>
      <dl class="grid summary">
        <?php foreach ([
            'مجموع مبالغ مثبت'=>$result['credit'], 'مجموع کسورات'=>$result['debit'],
            'شارژهای کیف پول'=>$totals['recharge'], 'کسورات سفارش‌ها'=>$totals['deduction'] + $totals['unused'] + ($totals['postpaidPodFee'] ?? 0),
            'کسورات POD تسویهٔ پس‌کرایه'=>$totals['postpaidPodFee'] ?? 0,
            'مبالغ تسویه‌شده'=>$totals['settlement'] + $totals['goods'] + $totals['packaging'],
            'هزینه بسته بندی - پس کرایه'=>$totals['postpaidSettlement'],
            'برگشت هزینه'=>$totals['refund'], 'هزینه دستی'=>$totals['expense'],
            'مثبت دستی'=>$totals['positive'], 'حق اشتراک'=>$totals['subscription'],
        ] as $label => $amount): ?>
          <div><dt><?= h($label) ?></dt><dd><bdi><?= h(rial($amount)) ?></bdi></dd></div>
        <?php endforeach; ?>
      </dl>
      <p class="hint"><?= h($result['count']) ?> سفارش، <?= $result['count'] - $skippedCount ?> بارکددار، <?= $skippedCount ?> بدون بارکد، <?= h($result['chargeCount']) ?> ردیف شارژ</p>
    </section>

    <?php foreach (['errors'=>'خطاهای داده', 'warnings'=>'هشدارهای محاسباتی'] as $key => $label): ?>
      <?php if ($result[$key] !== []): ?>
        <details class="panel" <?= $key === 'errors' ? 'open' : '' ?>>
          <summary><?= h($label) ?> (<?= ($result[$key . 'Count'] ?? count($result[$key])) ?>)</summary>
          <ul><?php foreach (array_slice($result[$key], 0, ReportRows::PAGE_SIZE) as $message): ?><li><?= h($message) ?></li><?php endforeach; ?></ul>
          <?php if (($result[$key . 'Count'] ?? count($result[$key])) > ReportRows::PAGE_SIZE): ?><p>۱۰۰ مورد اول نمایش داده شده است.</p><?php endif; ?>
        </details>
      <?php endif; ?>
    <?php endforeach; ?>

    <section class="panel">
      <h2>ریز سفارش‌های بارکددار</h2>
      <form method="post" action="<?= e(route('financial.export')) ?>" class="report-download">
        <?= csrf_field() ?>
        <input type="hidden" name="report" value="<?= h($reportToken) ?>">
        <button type="submit">دانلود ریز گزارش اکسل</button>
        <?php if (isset($totals['postpaidSettlement'], $totals['postalReceivable'])): ?>
          <button type="submit" name="format" value="summary">دانلود خلاصهٔ مالی اکسل</button>
        <?php endif; ?>
      </form>
      <div id="order-filters" data-url="<?= e(route('financial.report')) ?>" data-report="<?= h($reportToken) ?>"
           data-total="<?= h($result['count'] - $skippedCount) ?>"
           data-options="<?= h(json_encode($filterOptions, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>" hidden>
        <label class="barcode-filter">جست‌وجوی بارکد<input type="search" dir="ltr" id="barcode-filter" placeholder="00123, 00127"></label>
        <div id="filter-rules"></div>
        <div class="filter-actions">
          <button type="button" id="add-filter">افزودن شرط</button>
          <button type="button" id="clear-filters">پاک کردن فیلترها</button>
          <span id="filter-count" role="status"></span>
        </div>
      </div>
      <template id="filter-rule">
        <div class="filter-rule">
          <label>معیار
            <select class="filter-field">
              <option value="method">روش پرداخت</option>
              <option value="status">وضعیت</option>
              <option value="before">قبل از تاریخ</option>
              <option value="after">بعد از تاریخ</option>
              <option value="on">در تاریخ</option>
            </select>
          </label>
          <label>مقدار <select class="filter-value"></select></label>
          <label hidden>تاریخ شمسی <input class="filter-date" dir="ltr" placeholder="۱۴۰۵/۰۲/۱۵" autocomplete="off"></label>
          <button type="button" class="remove-filter">حذف شرط</button>
        </div>
      </template>
      <form method="post" action="<?= e(route('financial.export')) ?>" id="filtered-export" hidden>
        <?= csrf_field() ?>
        <input type="hidden" name="report" value="<?= h($reportToken) ?>">
        <input type="hidden" name="format" value="filtered">
        <input type="hidden" name="barcode">
        <input type="hidden" name="filters" value="[]">
        <button type="submit" class="table-download" aria-label="دانلود اکسل نتیجهٔ فیلترها"
                title="دانلود اکسل نتیجهٔ فیلترها"><span aria-hidden="true">↓</span></button>
      </form>
      <div class="scroll" tabindex="0" aria-label="جدول ریز سفارش‌ها">
        <table>
          <thead><tr>
            <?php foreach (['ردیف Excel', 'بارکد', 'تاریخ ثبت', 'روش پرداخت', 'وضعیت', 'مبلغ T', 'هزینه ارسال', 'کارمزد تاپین',
                'مبلغ کالا', 'تخفیف', 'پیش‌پرداخت', 'مبلغ تسویه', 'وضعیت تسویه', 'POD پنل فعال', 'کسورات', 'مبالغ مثبت', 'اثر خالص', 'رویدادها و قانون مالی'] as $label): ?>
              <th scope="col"><?= h($label) ?></th>
            <?php endforeach; ?>
          </tr></thead>
          <tbody id="order-rows">
          <?php $reportPage = $result['details']; require resource_path('views/financial/rows.php'); ?>
          </tbody>
        </table>
      </div>
      <div id="report-pages" class="filter-actions" hidden>
        <button type="button" id="report-previous">صفحهٔ قبل</button>
        <span id="report-page" aria-live="polite"></span>
        <button type="button" id="report-next">صفحهٔ بعد</button>
      </div>
    </section>

    <details class="panel">
      <summary>سفارش‌های کنارگذاشته‌شدهٔ بدون بارکد (<?= $skippedCount ?>)</summary>
      <?php if ($result['skipped'] !== []): ?>
        <div class="scroll"><table>
          <thead><tr><th>ردیف Excel</th><th>تاریخ</th><th>روش پرداخت</th><th>وضعیت</th></tr></thead>
          <tbody><?php foreach (array_slice($result['skipped'], 0, ReportRows::PAGE_SIZE) as $order): ?>
            <tr><td><?= h($order['row']) ?></td><td dir="ltr"><?= h($order['date']) ?></td>
              <td><?= h($order['method']) ?></td><td><?= h($order['status']) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php if ($skippedCount > ReportRows::PAGE_SIZE): ?><p>۱۰۰ مورد اول نمایش داده شده است.</p><?php endif; ?>
      <?php endif; ?>
    </details>
  <?php endif; ?>
  </div>
</div>
@endsection
