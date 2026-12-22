<?php

namespace App\Modules\Ingestion;

final class CaptchaDetector
{
    /**
     * Every e-GP page carries a sidebar login form whose script mentions a CAPTCHA. The owner approved
     * ignoring that form on 22 Dec 2026. A CAPTCHA anywhere else in the page counts.
     */
    public static function found(string $html): bool
    {
        $html = preg_replace('~<form\b[^>]*\bid="frmLogin".*?</form>~is', '', $html) ?? $html;
        $html = preg_replace('~<script\b[^>]*>(?:(?!</script>).)*?function checkLogin\(\)(?:(?!</script>).)*</script>~is', '', $html) ?? $html;

        return preg_match('/captcha|cf-challenge|verification code/i', $html) === 1;
    }
}
