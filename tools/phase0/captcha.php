<?php

/**
 * True when a page shows a CAPTCHA challenge.
 *
 * Every e-GP public page carries a sidebar login form whose script mentions a
 * CAPTCHA (seen 22 Dec 2026). That form and its checkLogin() script are removed
 * first, so only a CAPTCHA elsewhere in the page counts.
 */
function showsCaptcha(string $html): bool
{
    $html = preg_replace('~<form\b[^>]*\bid="frmLogin".*?</form>~is', '', $html) ?? $html;
    $html = preg_replace('~<script\b[^>]*>(?:(?!</script>).)*?function checkLogin\(\)(?:(?!</script>).)*</script>~is', '', $html) ?? $html;

    return preg_match('/captcha|cf-challenge|verification code/i', $html) === 1;
}
