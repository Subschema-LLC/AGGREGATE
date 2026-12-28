<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\ShowPastBanner;

use App\Entities\ConsentBanner\BannerContent;

/**
 * A single HTML file that runs a kept banner: the script and settings visitors
 * got, with the dates above it. It works offline and years later, because
 * nothing is loaded from this installation. Its content policy blocks every
 * request, so trying the buttons or the request form sends nothing, and it
 * keeps choices in memory only, so the banner opens as for a new visitor.
 */
final class BannerPage
{
    public const CONTENT_POLICY = "default-src 'none'; script-src 'unsafe-inline'; "
        ."style-src 'unsafe-inline'; img-src data:; form-action 'none'; base-uri 'none'";

    /** Only for the text above the banner, so nothing here changes how the banner looks. */
    private const STYLE = 'main{font:16px/1.5 system-ui,sans-serif;max-width:46rem;margin:2rem}'
        .'main h1{font-size:1.4rem}main dt{font-weight:600}main dd{margin:0 0 .6rem}'
        .'main code{overflow-wrap:anywhere}';

    /** Storage that lasts as long as the page, so a choice made here is gone when it reopens. */
    private const OWN_STORAGE = "['localStorage','sessionStorage'].forEach(function (name) {\n"
        ."  var kept = {};\n"
        ."  var store = {\n"
        ."    getItem: function (key) { return key in kept ? kept[key] : null; },\n"
        ."    setItem: function (key, value) { kept[key] = String(value); },\n"
        ."    removeItem: function (key) { delete kept[key]; }\n"
        ."  };\n"
        ."  Object.defineProperty(window, name, {get: function () { return store; }});\n"
        ."});";

    public static function html(BannerPeriod $period, ?BannerContent $content): string
    {
        $title = $period->label.' of '.$period->website;
        $facts = [
            'First served' => self::time($period->from),
            'Served until' => $period->until === null
                ? 'still the latest version when this page was made'
                : self::time($period->until),
            'Application release' => $period->release === '' ? 'not recorded' : $period->release,
            'Fingerprint (SHA-256)' => $period->fingerprint,
        ];
        $list = '';
        foreach ($facts as $name => $value) {
            $list .= '<dt>'.self::text($name).'</dt><dd><code>'.self::text($value)."</code></dd>\n";
        }
        $note = $content === null
            ? 'The banner was turned off for this website, so none was served.'
            : 'The banner on this page is the one that was served. Nothing you do here is saved '
                .'or sent, and the request form’s service keys were not kept.';

        return "<!doctype html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n"
            .'<meta http-equiv="Content-Security-Policy" content="'
            .self::text(self::CONTENT_POLICY)."\">\n"
            .'<meta name="viewport" content="width=device-width, initial-scale=1">'."\n"
            .'<title>'.self::text($title)."</title>\n<style>".self::STYLE."</style>\n</head>\n"
            .'<body><main><h1>'.self::text($title)."</h1>\n<p>".self::text($note)."</p>\n"
            ."<dl>\n".$list."</dl></main>\n"
            .($content === null ? '' : '<script>'.self::OWN_STORAGE."</script>\n<script>\n"
                .self::insideScriptElement($content->served())."\n</script>\n")
            ."</body>\n</html>\n";
    }

    /** Keeps text in the script, such as a comment, from ending the script element early. */
    private static function insideScriptElement(string $script): string
    {
        return str_ireplace(['</script', '<!--'], ['<\/script', '<\!--'], $script);
    }

    private static function time(\DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s').' UTC';
    }

    private static function text(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
