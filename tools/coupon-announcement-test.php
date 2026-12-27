<?php
declare(strict_types=1);

use App\Jobs\PromoJob;

require __DIR__ . '/../patch/app/Patch/Tehran.php';
require __DIR__ . '/../patch/app/Jobs/PromoJob.php';

function verify_post(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
}

$coupon = [
    'id' => 37,
    'code' => '40<leh',
    'enabled' => true,
    'start' => 1797758724,
    'end' => 1797931524,
    'credit' => 60,
    'percentage' => true,
];
$entry = ['coupon_id' => 37, 'title' => 'دعوت دوستان <دیجیتسل>', 'referral' => 30];

$post = PromoJob::couponCampaignPost('abc123', 'https://p.example/', $entry, $coupon, true, true, 'تومان');
$text = $post['text'];

verify_post(str_contains($text, '<b>دعوت دوستان &lt;دیجیتسل&gt;</b>'), 'escaped title');
verify_post(str_contains($text, '🔥 <b>۶۰٪ تخفیف ویژه</b>'), 'percentage headline');
verify_post(str_contains($text, 'ویژه‌ی کاربران جدید — فقط روی اولین خرید اشتراک'), 'new user first purchase');
verify_post(str_contains($text, '🎟 کد تخفیف: <code>40&lt;leh</code>'), 'code escaped and labelled');
verify_post(str_contains($text, '⏳ مهلت استفاده: تا ' . App\Patch\Tehran::display($coupon['end']) . ' به وقت تهران'), 'deadline');
verify_post(str_contains($text, '👥 <b>دعوت دوستان</b>'), 'referral heading');
verify_post(str_contains($text, 'تخفیف <b>۶۰٪</b>'), 'referral discount percent');
verify_post(str_contains($text, '<b>۳۰٪</b> از مبلغ خریدشان (بدون کارمزد درگاه) به حساب پورسانت شما اضافه می‌شود'), 'referral commission line');
verify_post(str_contains($text, 'این نرخ جایگزین پورسانت عادی همین خرید است و فقط تا پایان طرح معتبر است.'), 'referral replacement note');
verify_post(count($post['keyboard']) === 2, 'two button rows');
verify_post($post['keyboard'][0][0]['text'] === '🛒 خرید با ۶۰٪ تخفیف', 'buy label');
verify_post($post['keyboard'][0][0]['url'] === 'https://p.example/portal/plans?offer=abc123', 'buy url');
verify_post($post['keyboard'][1][0]['url'] === 'https://p.example/portal/affiliate#invite', 'invite url');
verify_post($post['keyboard'][1][0]['text'] === '👥 ۳۰٪ پاداش دعوت', 'invite reward label');

$plain = PromoJob::couponCampaignPost('abc123', 'https://p.example', ['coupon_id' => 37, 'title' => 'طرح ویژه', 'referral' => 0], $coupon, false, true);
verify_post(!str_contains($plain['text'], 'دعوت کنید'), 'no referral section');
verify_post(str_contains($plain['text'], '🎯 فقط روی اولین خرید اشتراک'), 'first purchase only');
verify_post(count($plain['keyboard']) === 1, 'single button');
verify_post($plain['keyboard'][0][0]['url'] === 'https://p.example/portal/plans?offer=abc123', 'trimmed site url');

$public = PromoJob::couponCampaignPost('x', 'https://p.example', ['title' => 'طرح', 'referral' => 70], ['code' => 'X0', 'credit' => 30, 'percentage' => true, 'end' => 1797931524], false, false);
verify_post(str_contains($public['text'], '۳۰٪ تخفیف ویژه'), 'public percent');
verify_post(str_contains($public['text'], '🎯 قابل استفاده برای همه کاربران'), 'public eligibility');
verify_post(!str_contains($public['text'], 'تازه‌ثبت‌نام'), 'no fresh restriction on public offer');
verify_post(str_contains($public['text'], '<b>۷۰٪</b>'), 'public referral rate');
verify_post($public['keyboard'][1][0]['text'] === '👥 ۷۰٪ پاداش دعوت', 'public invite reward label');

$newAudience = PromoJob::couponCampaignPost('x', 'https://p.example', ['title' => 'طرح', 'referral' => 0, 'audience' => 'new'], ['code' => 'X3', 'credit' => 30, 'percentage' => true, 'end' => 1797931524], false, false);
verify_post(str_contains($newAudience['text'], '🎯 ویژه‌ی کاربران جدید (بدون خرید قبلی)'), 'new audience line');
$oldAudience = PromoJob::couponCampaignPost('x', 'https://p.example', ['title' => 'طرح', 'referral' => 0, 'audience' => 'old'], ['code' => 'X4', 'credit' => 20, 'percentage' => true, 'end' => 1797931524], false, false);
verify_post(str_contains($oldAudience['text'], '🎯 ویژه‌ی مشتریان قدیمی (دارای خرید قبلی)'), 'old audience line');

$freshOnly = PromoJob::couponCampaignPost('x', 'https://p.example', ['title' => 'طرح', 'referral' => 12.5], ['code' => 'X1', 'credit' => 12.5, 'percentage' => true, 'end' => 1797931524], true, false);
verify_post(str_contains($freshOnly['text'], '🎯 ویژه‌ی کاربران تازه‌ثبت‌نام'), 'fresh only');
verify_post(str_contains($freshOnly['text'], '۱۲.۵٪ تخفیف ویژه'), 'decimal percent');
verify_post(str_contains($freshOnly['text'], '<b>۱۲.۵٪</b>'), 'decimal referral rate');

$amount = PromoJob::couponCampaignPost('x', 'https://p.example', ['title' => 'طرح', 'referral' => 0], ['code' => 'X2', 'credit' => 150000, 'percentage' => false, 'end' => 1797931524], false, false, 'تومان');
verify_post(str_contains($amount['text'], '۱۵۰٬۰۰۰ تومان تخفیف ویژه'), 'fixed amount with currency');
verify_post(!str_contains($amount['text'], 'اولین خرید'), 'no eligibility line');

$end = PromoJob::couponCampaignEnd('دعوت <ویژه>');
verify_post(str_contains($end, '<b>دعوت &lt;ویژه&gt;</b>'), 'end title escaped');
verify_post(str_contains($end, 'پایان رسید'), 'end notice');
$codedEnd = PromoJob::couponCampaignEnd('جشن شب یلدا', 'shabeyalda');
verify_post(str_contains($codedEnd, 'کد تخفیف <code>shabeyalda</code>'), 'end code');
verify_post(str_contains(PromoJob::couponCampaignEnd('طرح', '<b>'), '&lt;b&gt;'), 'end code escaped');

echo "Coupon announcement checks passed\n";
