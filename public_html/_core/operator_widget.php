<?php if (!defined('APP_ROOT')) exit; ?>
<section class="card operator-box" id="operator-assistant" data-operator-assistant data-csrf="<?= e(csrf_token()) ?>">
  <div class="section-head"><h2>دستیار اپراتور</h2><span class="badge confirmed">هوش مصنوعی</span></div>
  <p class="operator-intro">درخواست‌ها را مرور کنید، وقت آزاد پیدا کنید و متن تماس آماده کنید. پیشنهادها قبل از ثبت به بررسی شما نیاز دارند.</p>
  <div class="actions"><button class="abtn sm" type="button" data-operator-task="overview">چه کارهایی مانده؟</button><button class="abtn sm" type="button" data-operator-task="help">راهنمای تنظیمات</button><a class="abtn sm" href="appointments.php#new">پیدا کردن وقت آزاد</a></div>
  <div class="operator-messages" role="log" aria-live="polite" aria-label="گفت‌وگوی دستیار اپراتور"></div>
  <p class="operator-status" role="status"></p>
  <form class="operator-compose"><label class="field"><span>پیام به دستیار اپراتور</span><textarea name="message" maxlength="1000" required rows="2" placeholder="مثلاً: چطور رزرو را به تماس منشی تغییر بدهم؟"></textarea></label><button class="abtn primary" type="submit">ارسال</button></form>
  <p class="hint">برای کمک به پیگیری، مشخصات تماس و یادداشت پزشکی از پرونده ارسال نمی‌شود. در پیام آزاد اطلاعات حساس ننویسید. <a href="ai.php">تنظیم اتصال دستیار</a></p>
</section>
