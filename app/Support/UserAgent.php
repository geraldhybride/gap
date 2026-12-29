<?php

namespace App\Support;

/**
 * Lecture d'un « user agent » (0.19.0) : navigateur, système, appareil, robot connu. Déclaré par le visiteur, donc
 * facile à falsifier : un robot peut se présenter comme Chrome.
 */
class UserAgent
{
    /** Robots et outils : motif => nom. */
    private const BOTS = [
        'palo ?alto|cortex-xpanse' => 'Palo Alto Networks (relevé de sécurité)', 'censys' => 'Censys (relevé de sécurité)',
        'shodan' => 'Shodan (relevé de sécurité)', 'internet-?measurement|driftnet' => 'Internet Measurement (relevé)',
        'zgrab|masscan|nmap|nuclei|nikto|sqlmap|wpscan|dirbuster|gobuster|ffuf' => 'Outil de recherche de failles',
        'googlebot|google-inspectiontool|apis-google|googleother' => 'Google', 'bingbot' => 'Bing', 'applebot' => 'Apple',
        'gptbot|oai-searchbot|chatgpt' => 'OpenAI', 'claudebot|claude-user|claude-searchbot|anthropic' => 'Anthropic', 'perplexity' => 'Perplexity',
        'bytespider' => 'ByteDance', 'yandex' => 'Yandex', 'baiduspider' => 'Baidu', 'ahrefs' => 'Ahrefs', 'semrush' => 'Semrush', 'mj12bot' => 'Majestic',
        'facebookexternalhit|meta-external' => 'Meta', 'uptimerobot' => 'UptimeRobot',
        'curl/' => 'curl (ligne de commande)', 'wget' => 'Wget (ligne de commande)', 'python|aiohttp|httpx|scrapy' => 'Script Python',
        'go-http-client' => 'Programme Go', 'java/|okhttp|apache-httpclient' => 'Programme Java', 'node-fetch|axios|undici' => 'Programme Node.js',
        'libwww-perl|php/|guzzle|ruby' => 'Script', 'headlesschrome|puppeteer|playwright|phantomjs|selenium' => 'Navigateur automatisé',
        'bot\b|crawl|spider|scan|preflight|monitor' => 'Robot',
    ];

    private const BROWSERS = ['edg(?:e|a|ios)?/' => 'Edge', 'opr/|opera/' => 'Opera', 'samsungbrowser/' => 'Samsung Internet', 'vivaldi/' => 'Vivaldi',
        'firefox/|fxios/' => 'Firefox', 'chrome/|crios/' => 'Chrome', 'version/(?=[\d.]+.*safari)' => 'Safari', 'msie |trident.*rv:' => 'Internet Explorer'];

    private const SYSTEMS = ['windows nt 10' => 'Windows 10 ou 11', 'windows nt 6\.[23]' => 'Windows 8', 'windows nt 6\.1' => 'Windows 7', 'windows' => 'Windows ancien',
        'iphone' => 'iOS', 'ipad' => 'iPadOS', 'android' => 'Android', 'cros ' => 'ChromeOS', 'mac os x|macintosh' => 'macOS', 'linux|x11' => 'Linux'];

    /** @return array{browser: ?string, system: ?string, device: ?string, bot: ?string} */
    public static function parse(?string $userAgent): array
    {
        $ua = (string) $userAgent;
        $first = function (array $patterns) use ($ua): ?string {
            foreach ($patterns as $pattern => $name) {
                if (preg_match('~'.$pattern.'~i', $ua)) {
                    return $name;
                }
            }

            return null;
        };

        $browser = null;
        foreach (self::BROWSERS as $pattern => $name) {
            if (preg_match('~(?:'.$pattern.')(\d+)?~i', $ua, $match)) {
                $browser = trim($name.' '.($match[1] ?? ''));
                break;
            }
        }
        $system = $first(self::SYSTEMS);

        return [
            'browser' => $browser,
            'system' => $system,
            'device' => match (true) {
                $system === null => null,
                $system === 'iPadOS', $system === 'Android' && ! preg_match('/mobile/i', $ua) => 'Tablette',
                in_array($system, ['iOS', 'Android'], true) => 'Téléphone',
                default => 'Ordinateur',
            },
            'bot' => $ua === '' ? 'Aucun navigateur indiqué' : $first(self::BOTS),
        ];
    }

    /** « Chrome 150 · macOS », ou le nom du robot. */
    public static function label(?string $userAgent): string
    {
        $parsed = self::parse($userAgent);

        return $parsed['bot'] ?? (implode(' · ', array_filter([$parsed['browser'], $parsed['system']])) ?: 'Navigateur inconnu');
    }
}
