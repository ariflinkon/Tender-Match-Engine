<?php
/** Run: php tools/phase0/captcha-test.php */
require __DIR__ . '/captcha.php';

$login = '<form id="frmLogin" method="post"><input id="captcha"></form>'
    . '<script src="a.js"></script><script>function checkLogin(){ var a=$j("#captchahidden").val(); }</script>';
$cases = [
    'login sidebar only' => [$login . '<table id="resultTable"></table>', false],
    'plain page' => ['<p>Tender</p>', false],
    'challenge without sidebar' => ['<div class="g-recaptcha"></div>', true],
    'challenge beside sidebar' => [$login . '<div class="h-captcha"></div>', true],
    'challenge before sidebar' => ['<img src="/captcha.jpg">' . $login, true],
    'challenge script before login script' => ['<script>loadCaptcha()</script>' . $login, true],
    'verification code prompt' => ['<label>Enter verification code</label>', true],
];
$failed = 0;
foreach ($cases as $name => [$html, $expected]) {
    $ok = showsCaptcha($html) === $expected;
    $failed += $ok ? 0 : 1;
    echo $ok ? 'PASS' : 'FAIL', "  $name\n";
}
exit($failed ? 1 : 0);
