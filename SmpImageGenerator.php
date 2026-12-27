<?php

/**
 * Generates images from text for Instagram posts.
 * Uses GD library to render question text onto an image.
 */
class SmpImageGenerator
{
    // Regex pattern to match a balanced {…} group (up to 3 levels of nesting)
    private const BRACE_PATTERN = '\\{(?:[^{}]|\\{(?:[^{}]|\\{[^{}]*\\})*\\})*\\}';

    private int $width;
    private int $height;
    private array $bgColor;
    private array $textColor;
    private int $fontSize;
    private string $fontPath;
    private ?string $logoUrl;

    public function __construct()
    {
        $this->width = (int)(qa_opt(SmpConstants::OPT_IMAGE_WIDTH) ?: 1080);
        $this->height = (int)(qa_opt(SmpConstants::OPT_IMAGE_HEIGHT) ?: 1080);
        $this->bgColor = $this->hexToRgb(qa_opt(SmpConstants::OPT_IMAGE_BG_COLOR) ?: '#FFFFFF');
        $this->textColor = $this->hexToRgb(qa_opt(SmpConstants::OPT_IMAGE_TEXT_COLOR) ?: '#333333');
        $this->fontSize = (int)(qa_opt(SmpConstants::OPT_IMAGE_FONT_SIZE) ?: 28);
        $this->logoUrl = qa_opt(SmpConstants::OPT_IMAGE_LOGO_URL) ?: null;

        // Use a bundled font or system font
        $this->fontPath = __DIR__ . '/fonts/DejaVuSans.ttf';
        if (!file_exists($this->fontPath)) {
            // Fallback to common system fonts
            $systemFonts = [
                '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
                '/usr/share/fonts/TTF/DejaVuSans.ttf',
                '/usr/share/fonts/dejavu/DejaVuSans.ttf',
            ];
            foreach ($systemFonts as $sf) {
                if (file_exists($sf)) {
                    $this->fontPath = $sf;
                    break;
                }
            }
        }
    }

    /**
     * Generate an image from question text and return its public URL.
     *
     * @param string $text The question text (may contain HTML and MathJax/LaTeX)
     * @param string $title Optional title to display prominently
     * @param int|null $postId Optional post ID for unique filename
     * @return string|null Public URL of the generated image, or null on failure
     */
    public function generateFromText(string $text, string $title = '', ?int $postId = null, bool $portrait = false): ?string
    {
        // Extract options and question body as HTML (preserving MathJax)
        $questionHtml = '';
        $optionsHtml = [];
        $this->parseQuestionHtmlRaw($text, $questionHtml, $optionsHtml);

        $titleClean = htmlspecialchars(html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

        $w = $this->width;
        $h = $portrait ? max($this->height, (int)round($w * 1.25)) : $this->height;

        $customSiteName = qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME);
        $siteName = htmlspecialchars($customSiteName ?: qa_opt('site_title') ?: qa_opt('site_name') ?: '', ENT_QUOTES, 'UTF-8');
        $siteHost = htmlspecialchars(parse_url(qa_opt('site_url') ?: '', PHP_URL_HOST) ?: '', ENT_QUOTES, 'UTF-8');

        // Build options HTML
        $optionsDivs = '';
        foreach ($optionsHtml as $opt) {
            $label = htmlspecialchars($opt['label'], ENT_QUOTES, 'UTF-8');
            $optionsDivs .= '<div class="option"><div class="option-label">' . $label
                . '</div><div class="option-text">' . $opt['html'] . '</div></div>' . "\n";
        }

        // Build the full HTML page
        $html = $this->applyPortraitReadableStyles(
            $this->buildQotdHtml($questionHtml, $optionsDivs, $siteName, $siteHost, $w, $h, $titleClean),
            $portrait
        );

        // Pre-render math server-side via Node.js KaTeX
        $html = $this->renderMathServerSide($html);

        // Strip <span class="katex-mathml">...</span> (accessibility MathML) —
        // wkhtmltoimage's old WebKit ignores clip:rect and display:none on these
        $html = $this->stripKatexMathml($html);

        // Add -webkit- gradient prefixes for wkhtmltoimage (older WebKit)
        $html = $this->addWebkitGradients($html);

        // Write to temp file
        $tempHtml = tempnam(sys_get_temp_dir(), 'smp_qotd_') . '.html';
        $tempPng = tempnam(sys_get_temp_dir(), 'smp_qotd_') . '.png';
        file_put_contents($tempHtml, $html);

        // First pass: render at auto height to measure natural content height
        $measurePng = tempnam(sys_get_temp_dir(), 'smp_measure_') . '.png';
        $measureCmd = sprintf(
            'wkhtmltoimage --enable-local-file-access --disable-javascript --width %d --quality 50 --disable-smart-width --quiet %s %s 2>&1',
            $w,
            escapeshellarg($tempHtml),
            escapeshellarg($measurePng)
        );
        exec($measureCmd, $mOut, $mExit);

        $needsCompact = false;
        if ($mExit === 0 && file_exists($measurePng)) {
            $measureImg = @imagecreatefrompng($measurePng);
            if ($measureImg) {
                $naturalHeight = imagesy($measureImg);
                imagedestroy($measureImg);
                @unlink($measurePng);

                // If content exceeds the target height, retry with smaller font + clip
                if ($naturalHeight > $h + 80) {
                    $needsCompact = true;
                }
            } else {
                @unlink($measurePng);
            }
        } else {
            @unlink($measurePng);
        }

        // If content overflows, rebuild HTML with smaller fonts and a fade-clip at the bottom
        if ($needsCompact) {
            @unlink($tempHtml);

            $compactCss = '
.question-card p,.question-card{font-size:28px !important;line-height:1.4 !important}
.question-card ol,.question-card ul{font-size:27px !important;line-height:1.35 !important}
.question-card table{font-size:25px !important}
.question-card td,.question-card th{padding:5px 10px !important}
.question-card pre,.question-card code{font-size:25px !important}
.option-text{font-size:26px !important;line-height:1.3 !important}
.option{padding:10px 18px !important;margin-bottom:7px !important}
.option-label{width:36px !important;height:36px !important;min-width:36px !important;font-size:22px !important}
.badge span{font-size:18px !important;padding:5px 20px !important}
.content{padding:0 40px 72px !important}
.question-card{padding:18px 24px !important;margin-bottom:12px !important}
.content::after{content:"";position:absolute;bottom:72px;left:0;right:0;height:100px;background:linear-gradient(transparent,var(--bg-color,#ffffff));pointer-events:none;z-index:2}
';
            if ($portrait) {
                $compactCss .= "\n.question-card p,.question-card{font-size:38px !important;line-height:1.3 !important}"
                    . "\n.question-card ol,.question-card ul{font-size:34px !important;line-height:1.25 !important}"
                    . "\n.question-card table,.question-card pre,.question-card code{font-size:31px !important}"
                    . "\n.option-text{font-size:34px !important;line-height:1.25 !important}"
                    . "\n.option-label{font-size:27px !important}";
            }
            // Detect dark mode for fade gradient color
            $style = qa_opt(SmpConstants::OPT_IMAGE_STYLE) ?: 'light';
            if ($style === 'dark') {
                $compactCss = str_replace('var(--bg-color,#ffffff)', '#0f172a', $compactCss);
            }

            $html = $this->applyPortraitReadableStyles(
                $this->buildQotdHtml($questionHtml, $optionsDivs, $siteName, $siteHost, $w, $h, $titleClean),
                $portrait
            );
            // Inject compact CSS before </style>
            $html = str_replace('</style>', $compactCss . '</style>', $html);
            $html = $this->renderMathServerSide($html);
            $html = $this->stripKatexMathml($html);
            $html = $this->addWebkitGradients($html);

            $tempHtml = tempnam(sys_get_temp_dir(), 'smp_qotd_') . '.html';
            file_put_contents($tempHtml, $html);

            if ($portrait) {
                $compactMeasure = tempnam(sys_get_temp_dir(), 'smp_measure_') . '.png';
                $compactMeasureCmd = sprintf(
                    'wkhtmltoimage --enable-local-file-access --disable-javascript --width %d --quality 40 --disable-smart-width --quiet %s %s 2>&1',
                    $w,
                    escapeshellarg($tempHtml),
                    escapeshellarg($compactMeasure)
                );
                exec($compactMeasureCmd, $compactOut, $compactExit);
                $compactHeight = 0;
                if ($compactExit === 0 && file_exists($compactMeasure)) {
                    $compactImage = @imagecreatefrompng($compactMeasure);
                    if ($compactImage) {
                        $compactHeight = imagesy($compactImage);
                        imagedestroy($compactImage);
                    }
                }
                @unlink($compactMeasure);
                if ($compactHeight > $h + 40) {
                    @unlink($tempHtml);
                    @unlink($tempPng);
                    return null;
                }
            }
        }

        // Run wkhtmltoimage at fixed dimensions (no JS needed — math is pre-rendered)
        $cmd = sprintf(
            'wkhtmltoimage --enable-local-file-access --disable-javascript --width %d --height %d --quality 95 --disable-smart-width --quiet %s %s 2>&1',
            $w, $h,
            escapeshellarg($tempHtml),
            escapeshellarg($tempPng)
        );

        exec($cmd, $output, $exitCode);
        @unlink($tempHtml);

        if ($exitCode !== 0 || !file_exists($tempPng)) {
            @unlink($tempPng);
            return $this->generateFromTextGd($text, $title, $postId, $h, $portrait);
        }

        $img = imagecreatefrompng($tempPng);
        @unlink($tempPng);

        if (!$img) {
            return $this->generateFromTextGd($text, $title, $postId, $h, $portrait);
        }

        return $this->saveImage($img, 'smp_qotd_' . ($postId ?: uniqid()) . '_' . time());
    }

    private function applyPortraitReadableStyles(string $html, bool $portrait): string
    {
        if (!$portrait) {
            return $html;
        }
        $css = "\n.question-card p,.question-card{font-size:42px!important;line-height:1.4!important}"
            . "\n.question-card ol,.question-card ul{font-size:38px!important;line-height:1.35!important}"
            . "\n.question-card table,.question-card pre,.question-card code{font-size:34px!important}"
            . "\n.option-text{font-size:36px!important;line-height:1.3!important}"
            . "\n.option-label{font-size:28px!important}";
        return str_replace('</style>', $css . '</style>', $html);
    }

    /**
     * Pre-render $...$ and $$...$$ math to HTML using Node.js KaTeX.
     */
    private function renderMathServerSide(string $html): string
    {
        $script = __DIR__ . '/katex-render.js';
        if (!file_exists($script)) {
            return $html;
        }

        $proc = proc_open(
            ['node', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        if (!is_resource($proc)) {
            return $html;
        }

        fwrite($pipes[0], $html);
        fclose($pipes[0]);

        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($proc);
        return ($exitCode === 0 && !empty($output)) ? $output : $html;
    }

    /**
     * Strip <span class="katex-mathml">...</span> blocks from rendered HTML.
     * wkhtmltoimage's old WebKit doesn't reliably hide these via CSS.
     */
    private function stripKatexMathml(string $html): string
    {
        // katex-mathml contains <math>...</math> (no nested <span>), then closes with </span>
        return preg_replace('/<span class="katex-mathml"><math[\s\S]*?<\/math><\/span>/', '', $html) ?? $html;
    }

    /**
     * Build the HTML page for QOTD image rendering.
     */
    private function buildQotdHtml(string $questionHtml, string $optionsDivs, string $siteName, string $siteHost, int $w, int $h, string $titleText = ''): string
    {
        // Use local KaTeX CSS file (fonts load relative to it)
        $katexCssPath = __DIR__ . '/node_modules/katex/dist/katex.min.css';
        $katexCssUrl = file_exists($katexCssPath) ? 'file://' . $katexCssPath : 'https://cdn.jsdelivr.net/npm/katex@0.16.9/dist/katex.min.css';

        // Logo as base64 data URI for wkhtmltoimage compatibility
        $logoTag = '';
        if ($this->logoUrl && file_exists($this->logoUrl)) {
            $logoData = base64_encode(file_get_contents($this->logoUrl));
            $logoMime = mime_content_type($this->logoUrl) ?: 'image/png';
            $logoTag = '<img class="logo" src="data:' . $logoMime . ';base64,' . $logoData . '" alt="">';
        }

        $style = qa_opt(SmpConstants::OPT_IMAGE_STYLE) ?: 'light';

        if ($style === 'dark') {
            $customCss = SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_DARK);
            $css = !empty(trim($customCss ?? '')) ? $customCss : $this->getQotdCssDark();
        } else {
            $customCss = SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_LIGHT);
            $css = !empty(trim($customCss ?? '')) ? $customCss : $this->getQotdCssLight();
        }
        $css = str_replace(['{{WIDTH}}', '{{HEIGHT}}'], [$w, $h], $css);
        // Force-hide .katex-mathml (wkhtmltoimage's old WebKit doesn't support clip:rect)
        $css .= "\n.katex-mathml{display:none!important}\n";

        $customTemplate = SmpSettings::opt(SmpConstants::OPT_IMAGE_TEMPLATE);
        if (!empty(trim($customTemplate ?? ''))) {
            $template = $customTemplate;
        } else {
            $template = $this->getDefaultTemplate();
        }

        return str_replace(
            ['{{KATEX_CSS}}', '{{CSS}}', '{{SITE_NAME}}', '{{LOGO}}', '{{TITLE}}', '{{QUESTION}}', '{{OPTIONS}}', '{{SITE_URL}}'],
            [$katexCssUrl, $css, $siteName, $logoTag, $titleText, $questionHtml, $optionsDivs, $siteHost],
            $template
        );
    }

    private function getQotdCssLight(): string
    {
        return '
*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:#ffffff;font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#1a1a2e;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,#2563EB,#3B82F6,#60A5FA)}
.watermark{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-30deg);font-size:132px;font-weight:900;color:rgba(0,0,0,0.03);white-space:nowrap;pointer-events:none;z-index:0;letter-spacing:4px}
.header{text-align:center;padding:20px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto}
.badge{text-align:center;margin-bottom:12px;position:relative;z-index:1}
.badge span{display:inline-block;background:#2563EB;color:#fff;font-size:22px;font-weight:700;letter-spacing:2.5px;padding:7px 26px;border-radius:20px}
.q-title{text-align:center;padding:4px 50px 10px;font-size:26px;font-weight:600;color:#64748b;position:relative;z-index:1;letter-spacing:0.3px}
.content{padding:0 50px 72px;position:relative;z-index:1}
.question-card{background:#f8fafc;border-radius:14px;padding:24px 30px;border-left:5px solid #2563EB;margin-bottom:16px;box-shadow:0 2px 12px rgba(0,0,0,0.06)}
.question-card p,.question-card{font-size:36px;line-height:1.5;color:#1a1a2e}
.question-card ol,.question-card ul{margin:10px 0 10px 28px;font-size:34px;line-height:1.45;color:#334155}
.question-card ol li,.question-card ul li{margin-bottom:5px}
.question-card pre,.question-card code{font-family:"DejaVu Sans Mono","Courier New",monospace;background:#eef2ff;border-radius:6px;padding:2px 8px;font-size:31px;color:#3730a3}
.question-card pre{display:block;padding:12px 16px;margin:10px 0;overflow-x:hidden;white-space:pre-wrap}
.question-card table{border-collapse:collapse;margin:10px 0;font-size:31px}
.question-card td,.question-card th{border:1px solid #e2e8f0;padding:8px 14px}
.question-card img{max-width:100%;border-radius:8px}
.options{margin:0}
.option{background:#f1f5f9;border-radius:12px;padding:14px 22px;margin-bottom:10px;display:table;width:100%;border:1px solid #e2e8f0}
.option-label{display:table-cell;width:44px;height:44px;min-width:44px;border-radius:50%;background:#2563EB;text-align:center;vertical-align:middle;font-weight:700;font-size:26px;color:#fff}
.option-text{display:table-cell;vertical-align:middle;padding-left:20px;font-size:32px;line-height:1.4;color:#334155}
.branding{position:absolute;bottom:20px;left:50px;right:50px;border-top:2px solid #e2e8f0;padding-top:10px;display:flex;align-items:center;justify-content:space-between}
.branding .site{font-size:24px;font-weight:700;color:#64748b}
.branding .url{font-size:20px;color:#94a3b8}
.katex{font-size:1.05em!important;color:#1a1a2e!important}
.katex-display{margin:0.2em 0!important}
.katex .mfrac .frac-line{border-bottom-color:#1a1a2e!important}
.katex .vlist-t2 .vlist-r .vlist .mord,.katex .mord,.katex .mrel,.katex .mbin,.katex .mpunct,.katex .mopen,.katex .mclose,.katex .minner{color:#1a1a2e!important}
';
    }

    private function getQotdCssDark(): string
    {
        return '
*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:#0f172a;font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#e2e8f0;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,#6366f1,#8b5cf6,#a78bfa)}
.watermark{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-30deg);font-size:132px;font-weight:900;color:rgba(255,255,255,0.03);white-space:nowrap;pointer-events:none;z-index:0;letter-spacing:4px}
.header{text-align:center;padding:20px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto;filter:invert(1) brightness(1.2)}
.badge{text-align:center;margin-bottom:12px;position:relative;z-index:1}
.badge span{display:inline-block;background:#6366f1;color:#fff;font-size:22px;font-weight:700;letter-spacing:2.5px;padding:7px 26px;border-radius:20px}
.q-title{text-align:center;padding:4px 50px 10px;font-size:26px;font-weight:600;color:#94a3b8;position:relative;z-index:1;letter-spacing:0.3px}
.content{padding:0 50px 72px;position:relative;z-index:1}
.question-card{background:#1e293b;border-radius:14px;padding:24px 30px;border-left:5px solid #6366f1;margin-bottom:16px;box-shadow:0 2px 16px rgba(0,0,0,0.3)}
.question-card p,.question-card{font-size:36px;line-height:1.5;color:#e2e8f0}
.question-card ol,.question-card ul{margin:10px 0 10px 28px;font-size:34px;line-height:1.45;color:#cbd5e1}
.question-card ol li,.question-card ul li{margin-bottom:5px}
.question-card pre,.question-card code{font-family:"DejaVu Sans Mono","Courier New",monospace;background:#334155;border-radius:6px;padding:2px 8px;font-size:31px;color:#a5b4fc}
.question-card pre{display:block;padding:12px 16px;margin:10px 0;overflow-x:hidden;white-space:pre-wrap}
.question-card table{border-collapse:collapse;margin:10px 0;font-size:31px}
.question-card td,.question-card th{border:1px solid #334155;padding:8px 14px;color:#cbd5e1}
.question-card img{max-width:100%;border-radius:8px}
.options{margin:0}
.option{background:#1e293b;border-radius:12px;padding:14px 22px;margin-bottom:10px;display:table;width:100%;border:1px solid #334155}
.option-label{display:table-cell;width:44px;height:44px;min-width:44px;border-radius:50%;background:#6366f1;text-align:center;vertical-align:middle;font-weight:700;font-size:26px;color:#fff}
.option-text{display:table-cell;vertical-align:middle;padding-left:20px;font-size:32px;line-height:1.4;color:#cbd5e1}
.branding{position:absolute;bottom:20px;left:50px;right:50px;border-top:2px solid #334155;padding-top:10px;display:flex;align-items:center;justify-content:space-between}
.branding .site{font-size:24px;font-weight:700;color:#94a3b8}
.branding .url{font-size:20px;color:#64748b}
.katex{font-size:1.05em!important;color:#e2e8f0!important}
.katex-display{margin:0.2em 0!important}
.katex .mfrac .frac-line{border-bottom-color:#e2e8f0!important}
.katex .vlist-t2 .vlist-r .vlist .mord,.katex .mord,.katex .mrel,.katex .mbin,.katex .mpunct,.katex .mopen,.katex .mclose,.katex .minner{color:#e2e8f0!important}
';
    }

    private function getDefaultTemplate(): string
    {
        return '<!DOCTYPE html>
<html><head><meta charset="utf-8">
<link rel="stylesheet" href="{{KATEX_CSS}}">
<style>{{CSS}}</style></head><body>
<div class="accent-bar"></div>
<div class="watermark">{{SITE_NAME}}</div>
<div class="header">{{LOGO}}</div>
<div class="badge"><span>QUESTION OF THE DAY</span></div>
<div class="q-title">{{TITLE}}</div>
<div class="content">
<div class="question-card">{{QUESTION}}</div>
<div class="options">{{OPTIONS}}</div>
</div>
<div class="branding">
<span class="site">{{SITE_NAME}}</span>
<span class="url">{{SITE_URL}}</span>
</div>
</body></html>';
    }

    /**
     * Render an HTML string to a PNG image via wkhtmltoimage. Returns image URL or null.
     */
    private function renderHtmlToImage(string $html, string $prefix): ?string
    {
        $w = $this->width;
        $h = $this->height;
        $html = $this->addWebkitGradients($html);
        $tempHtml = tempnam(sys_get_temp_dir(), 'smp_' . $prefix . '_') . '.html';
        $tempPng = tempnam(sys_get_temp_dir(), 'smp_' . $prefix . '_') . '.png';
        file_put_contents($tempHtml, $html);

        $cmd = sprintf(
            'wkhtmltoimage --enable-local-file-access --disable-javascript --width %d --height %d --quality 95 --disable-smart-width --quiet %s %s 2>&1',
            $w, $h,
            escapeshellarg($tempHtml),
            escapeshellarg($tempPng)
        );
        exec($cmd, $output, $exitCode);
        @unlink($tempHtml);

        if ($exitCode !== 0 || !file_exists($tempPng)) {
            @unlink($tempPng);
            return null;
        }

        $img = imagecreatefrompng($tempPng);
        @unlink($tempPng);
        if (!$img) {
            return null;
        }

        return $this->saveImage($img, $prefix . '_' . time());
    }

    /**
     * Get common substitution data (logo tag, site name, site URL).
     */
    private function getCommonPlaceholders(): array
    {
        $logoTag = '';
        if ($this->logoUrl && file_exists($this->logoUrl)) {
            $logoData = base64_encode(file_get_contents($this->logoUrl));
            $logoMime = mime_content_type($this->logoUrl) ?: 'image/png';
            $logoTag = '<img class="logo" src="data:' . $logoMime . ';base64,' . $logoData . '" alt="">';
        }
        $customSiteName = qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME);
        $siteName = htmlspecialchars($customSiteName ?: qa_opt('site_title') ?: qa_opt('site_name') ?: '', ENT_QUOTES, 'UTF-8');
        $siteHost = htmlspecialchars(parse_url(qa_opt('site_url') ?: '', PHP_URL_HOST) ?: '', ENT_QUOTES, 'UTF-8');
        return ['logo' => $logoTag, 'siteName' => $siteName, 'siteUrl' => $siteHost];
    }

    /**
     * Build a full HTML page from a template, CSS, and placeholder values.
     */
    private function buildFromTemplate(string $templateOpt, string $cssLightOpt, string $cssDarkOpt, string $defaultTemplate, string $defaultCssLight, string $defaultCssDark, array $replacements): string
    {
        $template = SmpSettings::opt($templateOpt);
        if (empty(trim($template ?? ''))) {
            $template = $defaultTemplate;
        }
        $style = qa_opt(SmpConstants::OPT_IMAGE_STYLE) ?: 'light';
        if ($style === 'dark') {
            $css = SmpSettings::opt($cssDarkOpt);
            if (empty(trim($css ?? ''))) {
                $css = $defaultCssDark;
            }
        } else {
            $css = SmpSettings::opt($cssLightOpt);
            if (empty(trim($css ?? ''))) {
                $css = $defaultCssLight;
            }
        }
        $css = str_replace(['{{WIDTH}}', '{{HEIGHT}}'], [$this->width, $this->height], $css);
        $replacements['{{CSS}}'] = $css;

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    // ======================== Quote Templates ========================

    private function getDefaultQuoteTemplate(): string
    {
        return '<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>{{CSS}}</style></head><body>
<div class="accent-bar"></div>
<div class="header">{{LOGO}}</div>
<div class="badge"><span>QUOTE OF THE DAY</span></div>
<div class="quote-mark open">&ldquo;</div>
<div class="quote-body">{{QUOTE}}</div>
<div class="quote-mark close">&rdquo;</div>
<div class="attribution">{{ATTRIBUTION}}</div>
<div class="branding">
<span class="site">{{SITE_NAME}}</span>
<span class="url">{{SITE_URL}}</span>
</div>
<div class="hashtags">{{HASHTAGS}}</div>
</body></html>';
    }

    private function getDefaultQuoteCss(): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:linear-gradient(180deg,#2a1152 0%,#0d1b3e 100%);font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#fff;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,#c792ea,#89b4fa,#a78bfa)}
.header{text-align:center;padding:30px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto;filter:invert(1) brightness(1.5)}
.badge{text-align:center;margin:10px 0 20px;position:relative;z-index:1}
.badge span{display:inline-block;background:rgba(199,146,234,0.3);color:#c792ea;font-size:18px;font-weight:700;letter-spacing:3px;padding:6px 24px;border-radius:20px;border:1px solid rgba(199,146,234,0.4)}
.quote-mark{text-align:center;font-family:Georgia,"DejaVu Serif",serif;color:#c792ea;position:relative;z-index:1;line-height:1}
.quote-mark.open{font-size:120px;margin-bottom:-20px}
.quote-mark.close{font-size:60px;margin-top:-10px}
.quote-body{padding:0 80px;text-align:center;font-family:Georgia,"DejaVu Serif",serif;font-size:36px;line-height:1.6;color:#f0f0ff;position:relative;z-index:1}
.attribution{text-align:center;padding:20px 80px 0;font-size:24px;color:rgba(200,200,230,0.7);position:relative;z-index:1}
.branding{position:absolute;bottom:50px;left:50px;right:50px;border-top:1px solid rgba(255,255,255,0.1);padding-top:10px;display:flex;align-items:center;justify-content:space-between}
.branding .site{font-size:20px;font-weight:700;color:rgba(255,255,255,0.5)}
.branding .url{font-size:16px;color:rgba(255,255,255,0.3)}
.hashtags{position:absolute;bottom:18px;left:50px;right:50px;text-align:center;font-size:14px;color:rgba(199,146,234,0.5)}';
    }

    private function getDefaultQuoteCssDark(): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:linear-gradient(180deg,#1a0a2e 0%,#0a1628 100%);font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#fff;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,#a78bfa,#6366f1,#818cf8)}
.header{text-align:center;padding:30px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto;filter:invert(1) brightness(1.5)}
.badge{text-align:center;margin:10px 0 20px;position:relative;z-index:1}
.badge span{display:inline-block;background:rgba(139,92,246,0.3);color:#a78bfa;font-size:18px;font-weight:700;letter-spacing:3px;padding:6px 24px;border-radius:20px;border:1px solid rgba(139,92,246,0.4)}
.quote-mark{text-align:center;font-family:Georgia,"DejaVu Serif",serif;color:#a78bfa;position:relative;z-index:1;line-height:1}
.quote-mark.open{font-size:120px;margin-bottom:-20px}
.quote-mark.close{font-size:60px;margin-top:-10px}
.quote-body{padding:0 80px;text-align:center;font-family:Georgia,"DejaVu Serif",serif;font-size:36px;line-height:1.6;color:#e2e8f0;position:relative;z-index:1}
.attribution{text-align:center;padding:20px 80px 0;font-size:24px;color:rgba(148,163,184,0.7);position:relative;z-index:1}
.branding{position:absolute;bottom:50px;left:50px;right:50px;border-top:1px solid rgba(255,255,255,0.08);padding-top:10px;display:flex;align-items:center;justify-content:space-between}
.branding .site{font-size:20px;font-weight:700;color:rgba(255,255,255,0.4)}
.branding .url{font-size:16px;color:rgba(255,255,255,0.2)}
.hashtags{position:absolute;bottom:18px;left:50px;right:50px;text-align:center;font-size:14px;color:rgba(139,92,246,0.4)}';
    }

    // ======================== Exam Templates ========================

    public static function getDefaultExamTemplate(): string
    {
        return '<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>{{CSS}}</style></head><body>
<div class="ring r1"></div><div class="ring r2"></div>
<div class="top"><span class="logo-chip">{{LOGO}}</span></div>
<div class="kicker"><span>{{KICKER}}</span></div>
<div class="hook">{{HOOK}}</div>
<div class="title">{{TITLE}}</div>
<div class="stats">{{STATS}}</div>
<div class="cta"><span>Attempt now on {{SITE_URL}}</span></div>
<div class="footer">{{SITE_NAME}}</div>
</body></html>';
    }

    public static function getDefaultExamCss(): string
    {
        return self::buildExamCss(...self::examPalettes()[0]);
    }

    public static function getDefaultExamCssDark(): string
    {
        return self::buildExamCss('-webkit-linear-gradient(top,#050b1f 0%,#0f172a 60%,#1e1b4b 100%)', '#fbbf24', '#fbbf24', '#111827', '#bfdbfe');
    }

    /**
     * Light-style palettes rotated between exam posts: [background, accent, CTA bg, CTA text, subtitle].
     */
    public static function examPalettes(): array
    {
        return [
            ['-webkit-linear-gradient(top,#0b1d4a 0%,#1e3a8a 60%,#312e81 100%)', '#fbbf24', '#fff', '#1e3a8a', '#bfdbfe'],
            ['-webkit-linear-gradient(top,#042f2e 0%,#115e59 60%,#134e4a 100%)', '#fde047', '#fff', '#115e59', '#ccfbf1'],
            ['-webkit-linear-gradient(top,#3b0a1e 0%,#7f1d1d 60%,#450a0a 100%)', '#fcd34d', '#fff', '#7f1d1d', '#fecaca'],
            ['-webkit-linear-gradient(top,#111827 0%,#1f2937 60%,#0f172a 100%)', '#fb923c', '#fb923c', '#111827', '#e5e7eb'],
        ];
    }

    public static function examKickers(): array
    {
        return ['NEW TEST IS LIVE', 'FRESH MOCK TEST', 'TEST YOUR PREP', 'NEW PRACTICE TEST'];
    }

    // Old-syntax -webkit gradient is used directly because wkhtmltoimage misreads modern angle syntax
    private static function buildExamCss(string $bg, string $accent, string $ctaBg, string $ctaColor, string $subColor): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:' . $bg . ';font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#fff;position:relative;overflow:hidden}
.ring{position:absolute;border-radius:50%;border:60px solid rgba(251,191,36,0.08)}
.r1{width:620px;height:620px;top:-260px;right:-240px}
.r2{width:520px;height:520px;bottom:-280px;left:-220px;border-color:rgba(96,165,250,0.10)}
.top{text-align:center;padding-top:56px;position:relative}
.logo-chip{display:inline-block;background:#fff;border-radius:14px;padding:12px 22px}
.logo-chip .logo{height:44px;width:auto;display:block}
.kicker{text-align:center;margin-top:44px;position:relative}
.kicker span{display:inline-block;white-space:nowrap;background:' . $accent . ';color:#111827;font-size:22px;font-weight:800;letter-spacing:4px;padding:10px 28px;border-radius:6px}
.hook{margin:40px 70px 0;text-align:center;font-size:66px;font-weight:800;line-height:1.15;color:#fff;position:relative}
.title{margin:30px 90px 0;text-align:center;font-size:34px;font-weight:600;line-height:1.35;color:' . $subColor . ';position:relative}
.stats{position:absolute;left:52px;right:52px;bottom:280px}
.stats table{width:100%;table-layout:fixed;border-collapse:separate;border-spacing:18px 0}
.stats td{background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.18);border-radius:16px;text-align:center;padding:22px 0}
.stats .num{display:block;font-size:56px;font-weight:800;color:' . $accent . ';line-height:1.1}
.stats .lbl{display:block;font-size:22px;letter-spacing:2px;text-transform:uppercase;color:#dbeafe;margin-top:6px}
.cta{position:absolute;left:0;right:0;bottom:130px;text-align:center}
.cta span{display:inline-block;white-space:nowrap;background:' . $ctaBg . ';color:' . $ctaColor . ';font-size:30px;font-weight:800;padding:20px 46px;border-radius:50px}
.footer{position:absolute;left:0;right:0;bottom:56px;text-align:center;font-size:22px;font-weight:600;letter-spacing:1px;color:rgba(255,255,255,0.55)}';
    }

    /**
     * Build the stats row HTML (questions / minutes / marks) for the exam image.
     */
    public static function buildExamStatsHtml(array $details): string
    {
        $cells = '';
        foreach (['tests' => 'Tests', 'questions' => 'Questions', 'minutes' => 'Minutes', 'marks' => 'Marks'] as $key => $label) {
            if (!empty($details[$key])) {
                $cells .= '<td><span class="num">' . (int)$details[$key] . '</span><span class="lbl">' . $label . '</span></td>';
            }
        }
        return $cells === '' ? '' : '<table><tr>' . $cells . '</tr></table>';
    }

    // ======================== Job Templates ========================

    private function getDefaultJobTemplate(): string
    {
        return '<!DOCTYPE html>
<html><head><meta charset="utf-8">
<style>{{CSS}}</style></head><body>
<div class="accent-bar"></div>
<div class="header">{{LOGO}}</div>
<div class="icon">&#x2605;</div>
<div class="badge"><span>JOB OPENING</span></div>
<div class="title">{{TITLE}}</div>
<div class="cta">APPLY NOW</div>
<div class="branding">
<span class="site">{{SITE_NAME}}</span>
<span class="url">{{SITE_URL}}</span>
</div>
</body></html>';
    }

    private function getDefaultJobCss(): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:linear-gradient(180deg,#880e4f 0%,#311b92 100%);font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#fff;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:8px;background:linear-gradient(90deg,#ffa726,#ffb74d,#ffcc02)}
.header{text-align:center;padding:30px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto;filter:invert(1) brightness(1.5)}
.icon{text-align:center;font-size:80px;color:#ffb74d;margin:10px 0;position:relative;z-index:1}
.badge{text-align:center;margin:15px 0 30px;position:relative;z-index:1}
.badge span{display:inline-block;background:rgba(255,167,38,0.25);color:#fff;font-size:24px;font-weight:700;letter-spacing:3px;padding:8px 30px;border-radius:20px;border:1px solid rgba(255,167,38,0.4)}
.title{padding:0 80px;text-align:center;font-size:44px;font-weight:700;line-height:1.4;color:#fff;position:relative;z-index:1}
.cta{text-align:center;margin:40px auto 0;background:#ffa726;color:#311b42;font-size:22px;font-weight:700;letter-spacing:2px;padding:12px 40px;border-radius:8px;display:inline-block;position:relative;left:50%;transform:translateX(-50%)}
.branding{position:absolute;bottom:30px;left:50px;right:50px;border-top:1px solid rgba(255,255,255,0.15);padding-top:12px;display:flex;align-items:center;justify-content:space-between}
.branding .site{font-size:20px;font-weight:700;color:rgba(255,255,255,0.5)}
.branding .url{font-size:16px;color:rgba(255,255,255,0.3)}';
    }

    private function getDefaultJobCssDark(): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:linear-gradient(180deg,#2d0a1e 0%,#1a0e3a 100%);font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#fff;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:8px;background:linear-gradient(90deg,#fb923c,#f97316,#fdba74)}
.header{text-align:center;padding:30px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto;filter:invert(1) brightness(1.5)}
.icon{text-align:center;font-size:80px;color:#fb923c;margin:10px 0;position:relative;z-index:1}
.badge{text-align:center;margin:15px 0 30px;position:relative;z-index:1}
.badge span{display:inline-block;background:rgba(251,146,60,0.2);color:#fdba74;font-size:24px;font-weight:700;letter-spacing:3px;padding:8px 30px;border-radius:20px;border:1px solid rgba(251,146,60,0.3)}
.title{padding:0 80px;text-align:center;font-size:44px;font-weight:700;line-height:1.4;color:#e2e8f0;position:relative;z-index:1}
.cta{text-align:center;margin:40px auto 0;background:#fb923c;color:#1a0e3a;font-size:22px;font-weight:700;letter-spacing:2px;padding:12px 40px;border-radius:8px;display:inline-block;position:relative;left:50%;transform:translateX(-50%)}
.branding{position:absolute;bottom:30px;left:50px;right:50px;border-top:1px solid rgba(255,255,255,0.08);padding-top:12px;display:flex;align-items:center;justify-content:space-between}
.branding .site{font-size:20px;font-weight:700;color:rgba(255,255,255,0.4)}
.branding .url{font-size:16px;color:rgba(255,255,255,0.2)}';
    }

    /**
     * Parse question HTML keeping raw HTML (for wkhtmltoimage rendering).
     * Extracts options from <ol><li> as structured data with HTML preserved.
     */
    private function parseQuestionHtmlRaw(string $html, string &$questionHtml, array &$options): void
    {
        $options = [];

        // Find ALL <ol>...</ol> blocks
        if (preg_match_all('/<ol\b[^>]*>.*?<\/ol>/is', $html, $allOlMatches, PREG_OFFSET_CAPTURE)) {
            // Only the LAST <ol> is treated as answer options
            $lastOl = end($allOlMatches[0]);
            $lastOlHtml = $lastOl[0];
            $lastOlOffset = $lastOl[1];

            $style = 'upper-alpha';
            if (preg_match('/list-style-type:\s*([a-z-]+)/i', $lastOlHtml, $sm)) {
                $style = strtolower(trim($sm[1], "; \t"));
            }

            preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $lastOlHtml, $liMatches);
            if (!empty($liMatches[1])) {
                foreach ($liMatches[1] as $i => $liContent) {
                    $label = $this->getOptionLabel($style, $i);
                    $options[] = ['label' => $label, 'html' => trim($liContent)];
                }
            }

            // Remove only the last <ol> from the body; keep all others
            $questionHtml = substr($html, 0, $lastOlOffset)
                . substr($html, $lastOlOffset + strlen($lastOlHtml));
        } else {
            $questionHtml = $html;
        }

        $questionHtml = trim($questionHtml);
    }

    /**
     * Fallback: generate QOTD image using GD when wkhtmltoimage is unavailable.
     */
    private function generateFromTextGd(string $text, string $title = '', ?int $postId = null, ?int $targetHeight = null, bool $portrait = false): ?string
    {
        if (!extension_loaded('gd')) {
            return null;
        }

        $text = $this->convertMathJaxToUnicode($text);
        $title = $this->convertMathJaxToUnicode($title);

        $questionBody = '';
        $options = [];
        $this->parseQuestionHtml($text, $questionBody, $options);
        $title = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');

        $w = $this->width;
        $h = $targetHeight ?? $this->height;

        $img = imagecreatetruecolor($w, $h);
        if (!$img) return null;
        imagesavealpha($img, true);

        $topR = 15; $topG = 23; $topB = 42;
        $botR = 30; $botG = 58; $botB = 95;
        for ($y = 0; $y < $h; $y++) {
            $ratio = $y / max($h - 1, 1);
            $r = (int)($topR + ($botR - $topR) * $ratio);
            $g = (int)($topG + ($botG - $topG) * $ratio);
            $b = (int)($topB + ($botB - $topB) * $ratio);
            $lineCol = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $w - 1, $y, $lineCol);
        }

        $circleCol = imagecolorallocatealpha($img, 255, 255, 255, 118);
        imagefilledellipse($img, (int)($w * 0.90), (int)($h * 0.08), 200, 200, $circleCol);
        imagefilledellipse($img, (int)($w * 0.08), (int)($h * 0.92), 150, 150, $circleCol);

        $primaryCol = imagecolorallocate($img, 59, 130, 246);
        imagefilledrectangle($img, 0, 0, $w - 1, 6, $primaryCol);

        $padding = 60;
        $innerW = $w - 2 * $padding;
        $yOffset = 40;

        $fontRegular = $this->fontPath;
        $fontBold = str_replace('DejaVuSans.ttf', 'DejaVuSans-Bold.ttf', $this->fontPath);
        if (!file_exists($fontBold)) $fontBold = $fontRegular;
        $white = imagecolorallocate($img, 255, 255, 255);

        // Badge
        $badgeText = 'QUESTION OF THE DAY';
        $badgeSize = 14;
        $badgeBox = imagettfbbox($badgeSize, 0, $fontBold, $badgeText);
        $badgeW = abs($badgeBox[2] - $badgeBox[0]);
        $badgeH = abs($badgeBox[7] - $badgeBox[1]);
        $badgePadX = 20; $badgePadY = 8;
        $badgeX = (int)(($w - $badgeW - 2 * $badgePadX) / 2);
        $pillBg = imagecolorallocatealpha($img, 59, 130, 246, 60);
        $this->drawRoundedRect($img, $badgeX, (int)$yOffset, $badgeX + $badgeW + 2 * $badgePadX, (int)($yOffset + $badgeH + 2 * $badgePadY), 14, $pillBg);
        imagettftext($img, $badgeSize, 0, $badgeX + $badgePadX, (int)($yOffset + $badgePadY + $badgeSize), $white, $fontBold, $badgeText);
        $yOffset += $badgeH + 2 * $badgePadY + 25;

        // Question card
        $cardBg = imagecolorallocatealpha($img, 255, 255, 255, 108);
        $cardPadding = 28;
        $qFontSize = $portrait ? 34 : 22;
        $qLen = mb_strlen($questionBody);
        if ($qLen > 300) $qFontSize = $portrait ? 28 : 18;
        elseif ($qLen > 200) $qFontSize = $portrait ? 31 : 20;
        $qInnerW = $innerW - 2 * $cardPadding;
        $wrappedQ = $this->wrapText($questionBody, $qFontSize, $qInnerW);
        $qLineH = $qFontSize + 10;
        $maxQLines = $portrait ? (empty($options) ? 18 : 10) : (empty($options) ? 18 : (count($options) <= 4 ? 7 : 5));
        if (count($wrappedQ) > $maxQLines) {
            if ($portrait) {
                imagedestroy($img);
                return null;
            }
            $wrappedQ = array_slice($wrappedQ, 0, $maxQLines);
            $wrappedQ[$maxQLines - 1] .= '...';
        }
        $qCardH = count($wrappedQ) * $qLineH + 2 * $cardPadding;
        $this->drawRoundedRect($img, $padding, (int)$yOffset, $padding + $innerW, (int)($yOffset + $qCardH), 16, $cardBg);
        $accentBar = imagecolorallocate($img, 66, 133, 244);
        $this->drawRoundedRect($img, $padding, (int)$yOffset, $padding + 4, (int)($yOffset + $qCardH), 2, $accentBar);
        $qTextCol = imagecolorallocate($img, 232, 234, 237);
        $qTxtY = $yOffset + $cardPadding;
        foreach ($wrappedQ as $line) {
            imagettftext($img, $qFontSize, 0, $padding + $cardPadding + 8, (int)($qTxtY + $qFontSize), $qTextCol, $fontRegular, $line);
            $qTxtY += $qLineH;
        }
        $yOffset += $qCardH + 20;

        // Options
        if (!empty($options)) {
            $optFontSize = $portrait ? 28 : 18; $optLineH = $optFontSize + 8; $optPadY = 16;
            $circleD = 38; $optGap = 12; $optTextXOffset = $circleD + 24; $labelSize = 15;
            $maxOptLen = 0;
            foreach ($options as $opt) $maxOptLen = max($maxOptLen, mb_strlen($opt['text']));
            if ($maxOptLen > 80 || count($options) > 4) { $optFontSize = $portrait ? 24 : 16; $optLineH = $optFontSize + 8; }
            $optInnerW = $innerW - $optTextXOffset - 24;
            $optSurfaceBg = imagecolorallocatealpha($img, 255, 255, 255, 112);
            $optTextCol = imagecolorallocate($img, 220, 230, 245);
            $circleBg = imagecolorallocate($img, 59, 130, 246);
            foreach ($options as $opt) {
                $wrappedOpt = $this->wrapText($opt['text'], $optFontSize, $optInnerW);
                $boxH = max($circleD + 8, count($wrappedOpt) * $optLineH + 2 * $optPadY);
                if ($yOffset + $boxH + $optGap > $h - 80) {
                    if ($portrait) {
                        imagedestroy($img);
                        return null;
                    }
                    break;
                }
                $this->drawRoundedRect($img, $padding, (int)$yOffset, $padding + $innerW, (int)($yOffset + $boxH), 12, $optSurfaceBg);
                $circleCX = $padding + 16 + (int)($circleD / 2);
                $circleCY = (int)($yOffset + $boxH / 2);
                imagefilledellipse($img, $circleCX, $circleCY, $circleD, $circleD, $circleBg);
                $lblBox = imagettfbbox($labelSize, 0, $fontBold, $opt['label']);
                $lblTxtW = abs($lblBox[2] - $lblBox[0]); $lblTxtH = abs($lblBox[7] - $lblBox[1]);
                imagettftext($img, $labelSize, 0, $circleCX - (int)($lblTxtW / 2), $circleCY + (int)($lblTxtH / 2), $white, $fontBold, $opt['label']);
                $optTxtX = $padding + $optTextXOffset; $optTxtY = $yOffset + $optPadY;
                foreach ($wrappedOpt as $optLine) {
                    imagettftext($img, $optFontSize, 0, $optTxtX, (int)($optTxtY + $optFontSize), $optTextCol, $fontRegular, $optLine);
                    $optTxtY += $optLineH;
                }
                $yOffset += $boxH + $optGap;
            }
        }

        $this->drawBranding($img, $w, $h, $padding, $fontBold, $white);
        return $this->saveImage($img, 'smp_qotd_' . ($postId ?: uniqid()) . '_' . time());
    }

    /**
     * Draw a filled rounded rectangle using GD.
     */
    private function drawRoundedRect($img, int $x1, int $y1, int $x2, int $y2, int $radius, $color): void
    {
        $radius = min($radius, (int)(($x2 - $x1) / 2), (int)(($y2 - $y1) / 2));
        if ($radius < 1) {
            imagefilledrectangle($img, $x1, $y1, $x2, $y2, $color);
            return;
        }
        // Center rectangles
        imagefilledrectangle($img, $x1 + $radius, $y1, $x2 - $radius, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $radius, $x2, $y2 - $radius, $color);
        // Four corner circles
        imagefilledellipse($img, $x1 + $radius, $y1 + $radius, $radius * 2, $radius * 2, $color);
        imagefilledellipse($img, $x2 - $radius, $y1 + $radius, $radius * 2, $radius * 2, $color);
        imagefilledellipse($img, $x1 + $radius, $y2 - $radius, $radius * 2, $radius * 2, $color);
        imagefilledellipse($img, $x2 - $radius, $y2 - $radius, $radius * 2, $radius * 2, $color);
    }

    /**
     * Parse question HTML into question body text and structured options.
     */
    private function parseQuestionHtml(string $html, string &$questionBody, array &$options): void
    {
        $options = [];

        // Extract options from <ol><li> before stripping
        $htmlWithoutOl = preg_replace_callback('/<ol\b[^>]*>(.*?)<\/ol>/is', function ($olMatch) use (&$options) {
            $olTag = $olMatch[0];
            $style = 'upper-alpha';
            if (preg_match('/list-style-type:\s*([a-z-]+)/i', $olTag, $sm)) {
                $style = strtolower(trim($sm[1], "; \t"));
            }

            preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $olMatch[1], $liMatches);
            if (!empty($liMatches[1])) {
                foreach ($liMatches[1] as $i => $liContent) {
                    $label = $this->getOptionLabel($style, $i);
                    // Convert MathJax inside option, then strip tags
                    $optText = $this->convertMathJaxToUnicode($liContent);
                    $optText = trim(html_entity_decode(strip_tags($optText), ENT_QUOTES, 'UTF-8'));
                    $options[] = ['label' => $label, 'text' => $optText];
                }
            }
            return ''; // remove <ol> from body
        }, $html);

        // Question body = everything except the options
        $questionBody = html_entity_decode(strip_tags($htmlWithoutOl), ENT_QUOTES, 'UTF-8');
        $questionBody = preg_replace('/\n{2,}/', "\n", trim($questionBody));
        // Remove any trailing whitespace/newlines
        $questionBody = trim($questionBody);
    }

    /**
     * Word-wrap text to fit within a given pixel width.
     */
    private function wrapText(string $text, int $fontSize, int $maxWidth): array
    {
        $lines = [];
        $paragraphs = explode("\n", $text);

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                $lines[] = '';
                continue;
            }

            $words = explode(' ', $paragraph);
            $currentLine = '';

            foreach ($words as $word) {
                $testLine = $currentLine === '' ? $word : $currentLine . ' ' . $word;
                $bbox = imagettfbbox($fontSize, 0, $this->fontPath, $testLine);
                $lineWidth = abs($bbox[2] - $bbox[0]);

                if ($lineWidth > $maxWidth && $currentLine !== '') {
                    $lines[] = $currentLine;
                    $currentLine = $word;
                } else {
                    $currentLine = $testLine;
                }
            }

            if ($currentLine !== '') {
                $lines[] = $currentLine;
            }
        }

        return $lines;
    }

    /**
     * Convert HTML ordered lists (<ol><li>) to text with A), B), C) labels.
     * Handles list-style-type: upper-alpha, lower-alpha, decimal, roman.
     */
    private function convertHtmlOptionsToText(string $html): string
    {
        // Match <ol ...> ... </ol> blocks
        return preg_replace_callback('/<ol\b[^>]*>(.*?)<\/ol>/is', function ($olMatch) {
            $olTag = $olMatch[0];
            $olContent = $olMatch[1];

            // Determine starting style
            $style = 'upper-alpha'; // default
            if (preg_match('/list-style-type:\s*([a-z-]+)/i', $olTag, $sm)) {
                $style = strtolower(trim($sm[1], "; \t"));
            }

            // Extract <li> items
            preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $olContent, $liMatches);
            if (empty($liMatches[1])) {
                return $olMatch[0]; // no list items found, return as-is
            }

            $result = "\n";
            foreach ($liMatches[1] as $i => $liContent) {
                $label = $this->getOptionLabel($style, $i);
                $liText = trim($liContent);
                $result .= $label . ') ' . $liText . "\n";
            }
            return $result;
        }, $html);
    }

    /**
     * Get the option label for a given index based on list style.
     */
    private function getOptionLabel(string $style, int $index): string
    {
        switch ($style) {
            case 'upper-alpha':
            case 'upper-latin':
                return chr(65 + $index); // A, B, C, D
            case 'lower-alpha':
            case 'lower-latin':
                return chr(97 + $index); // a, b, c, d
            case 'upper-roman':
                $romans = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];
                return $romans[$index] ?? (string)($index + 1);
            case 'lower-roman':
                $romans = ['i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x'];
                return $romans[$index] ?? (string)($index + 1);
            case 'decimal':
                return (string)($index + 1);
            default:
                return chr(65 + $index); // default to A, B, C, D
        }
    }

    /**
     * Convert MathJax/LaTeX notation to Unicode approximation for image rendering.
     * Handles $...$ inline math and common LaTeX commands.
     */
    public function convertMathJaxToUnicode(string $text): string
    {
        return self::mathToUnicode($text);
    }

    /**
     * Replace the MathJax/KaTeX math ($$...$$, $...$, \(...\), \[...\]) in plain text with a Unicode
     * approximation (also used for meta descriptions and titles).
     */
    public static function mathToUnicode(string $text): string
    {
        $convert = function ($m) {
            return self::latexToUnicode($m[1]);
        };
        $display = function ($m) {
            return ' ' . self::latexToUnicode($m[1]) . ' ';
        };
        $text = preg_replace_callback('/\$\$(.+?)\$\$/s', $display, $text);
        $text = preg_replace_callback('/\\\\\[(.+?)\\\\\]/s', $display, $text);
        $text = preg_replace_callback('/(?<![\$\\\\])\$(?!\$)(.+?)(?<![\$\\\\])\$(?!\$)/s', $convert, $text);
        $text = preg_replace_callback('/\\\\\((.+?)\\\\\)/s', $convert, $text);
        return str_replace('\\$', '$', $text);
    }

    /** Characters each command stands for; commands are matched as whole words (\le never matches \left). */
    private const LATEX_COMMANDS = [
        'alpha'=>'α', 'beta'=>'β', 'gamma'=>'γ', 'delta'=>'δ', 'epsilon'=>'ε', 'varepsilon'=>'ε',
        'zeta'=>'ζ', 'eta'=>'η', 'theta'=>'θ', 'vartheta'=>'ϑ', 'iota'=>'ι', 'kappa'=>'κ',
        'lambda'=>'λ', 'mu'=>'μ', 'nu'=>'ν', 'xi'=>'ξ', 'pi'=>'π', 'varpi'=>'ϖ',
        'rho'=>'ρ', 'varrho'=>'ϱ', 'sigma'=>'σ', 'varsigma'=>'ς', 'tau'=>'τ', 'upsilon'=>'υ',
        'phi'=>'φ', 'varphi'=>'φ', 'chi'=>'χ', 'psi'=>'ψ', 'omega'=>'ω',
        'Gamma'=>'Γ', 'Delta'=>'Δ', 'Theta'=>'Θ', 'Lambda'=>'Λ', 'Xi'=>'Ξ', 'Pi'=>'Π',
        'Sigma'=>'Σ', 'Upsilon'=>'Υ', 'Phi'=>'Φ', 'Psi'=>'Ψ', 'Omega'=>'Ω',
        'leftrightarrow'=>'↔', 'Leftrightarrow'=>'⇔', 'longrightarrow'=>'⟶', 'Longrightarrow'=>'⟹',
        'rightarrow'=>'→', 'leftarrow'=>'←', 'Rightarrow'=>'⇒', 'Leftarrow'=>'⇐',
        'uparrow'=>'↑', 'downarrow'=>'↓', 'mapsto'=>'↦', 'to'=>'→', 'gets'=>'←',
        'implies'=>'⟹', 'impliedby'=>'⟸', 'iff'=>'⟺',
        'subseteq'=>'⊆', 'supseteq'=>'⊇', 'subset'=>'⊂', 'supset'=>'⊃', 'subsetneq'=>'⊊', 'supsetneq'=>'⊋',
        'in'=>'∈', 'notin'=>'∉', 'ni'=>'∋', 'emptyset'=>'∅', 'varnothing'=>'∅',
        'cup'=>'∪', 'cap'=>'∩', 'bigcup'=>'⋃', 'bigcap'=>'⋂', 'setminus'=>'∖',
        'infty'=>'∞', 'partial'=>'∂', 'nabla'=>'∇', 'forall'=>'∀', 'exists'=>'∃', 'nexists'=>'∄',
        'approx'=>'≈', 'equiv'=>'≡', 'cong'=>'≅', 'simeq'=>'≃', 'sim'=>'∼', 'propto'=>'∝',
        'times'=>'×', 'div'=>'÷', 'cdot'=>'·', 'ast'=>'∗', 'star'=>'⋆', 'circ'=>'∘', 'bullet'=>'•',
        'leq'=>'≤', 'geq'=>'≥', 'le'=>'≤', 'ge'=>'≥', 'leqslant'=>'≤', 'geqslant'=>'≥',
        'neq'=>'≠', 'ne'=>'≠', 'lt'=>'<', 'gt'=>'>', 'll'=>'≪', 'gg'=>'≫', 'prec'=>'≺', 'succ'=>'≻',
        'neg'=>'¬', 'lnot'=>'¬', 'land'=>'∧', 'lor'=>'∨', 'wedge'=>'∧', 'vee'=>'∨',
        'oplus'=>'⊕', 'otimes'=>'⊗', 'odot'=>'⊙', 'top'=>'⊤', 'bot'=>'⊥', 'vdash'=>'⊢', 'models'=>'⊨',
        'mid'=>'|', 'vert'=>'|', 'lvert'=>'|', 'rvert'=>'|', 'Vert'=>'‖', 'lVert'=>'‖', 'rVert'=>'‖',
        'langle'=>'⟨', 'rangle'=>'⟩', 'lfloor'=>'⌊', 'rfloor'=>'⌋', 'lceil'=>'⌈', 'rceil'=>'⌉',
        'int'=>'∫', 'oint'=>'∮', 'sum'=>'Σ', 'prod'=>'Π',
        'ldots'=>'…', 'dots'=>'…', 'dotsc'=>'…', 'dotsb'=>'…', 'cdots'=>'⋯', 'vdots'=>'⋮', 'ddots'=>'⋱',
        'pm'=>'±', 'mp'=>'∓', 'prime'=>'′', 'aleph'=>'ℵ', 'ell'=>'ℓ', 'hbar'=>'ℏ', 'angle'=>'∠',
        'triangle'=>'△', 'square'=>'□', 'checkmark'=>'✓', 'degree'=>'°', 'perp'=>'⊥', 'parallel'=>'∥',
        'log'=>'log', 'ln'=>'ln', 'lg'=>'lg', 'exp'=>'exp', 'sin'=>'sin', 'cos'=>'cos', 'tan'=>'tan',
        'cot'=>'cot', 'sec'=>'sec', 'csc'=>'csc', 'arcsin'=>'arcsin', 'arccos'=>'arccos', 'arctan'=>'arctan',
        'sinh'=>'sinh', 'cosh'=>'cosh', 'tanh'=>'tanh', 'max'=>'max', 'min'=>'min', 'sup'=>'sup', 'inf'=>'inf',
        'lim'=>'lim', 'limsup'=>'lim sup', 'liminf'=>'lim inf', 'det'=>'det', 'dim'=>'dim', 'ker'=>'ker',
        'gcd'=>'gcd', 'lcm'=>'lcm', 'deg'=>'deg', 'arg'=>'arg', 'Pr'=>'Pr', 'mod'=>' mod ', 'bmod'=>' mod ',
        'quad'=>' ', 'qquad'=>' ', 'space'=>' ',
    ];

    /** Combining marks for accents: \hat{x} → x̂ etc. */
    private const LATEX_ACCENTS = [
        'hat'=>"\u{0302}", 'widehat'=>"\u{0302}", 'bar'=>"\u{0304}", 'overline'=>"\u{0305}",
        'tilde'=>"\u{0303}", 'widetilde'=>"\u{0303}", 'vec'=>"\u{20D7}", 'overrightarrow'=>"\u{20D7}",
        'dot'=>"\u{0307}", 'ddot'=>"\u{0308}", 'underline'=>"\u{0332}",
    ];

    /**
     * Convert a LaTeX math expression to a Unicode approximation.
     */
    private static function latexToUnicode(string $latex): string
    {
        $s = trim(html_entity_decode($latex, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $braceRe = self::BRACE_PATTERN;
        $inner = function ($group) {
            return self::latexToUnicode(substr($group, 1, -1));
        };

        // Environments: matrices, cases, arrays and aligned blocks become rows separated by "; "
        $s = preg_replace_callback('/\\\\begin\{([^{}]+)\}(.*?)\\\\end\{\1\}/s', function ($m) {
            $env = rtrim($m[1], '*');
            $body = $m[2];
            if (in_array($env, ['array', 'tabular'], true)) {
                $body = preg_replace('/^\s*' . self::BRACE_PATTERN . '/', '', $body);
            }
            $body = preg_replace('/\\\\hline/', '', $body);
            $rows = array_filter(array_map('trim', preg_split('/\\\\\\\\/', $body)), 'strlen');
            $rowTexts = [];
            foreach ($rows as $row) {
                $rowTexts[] = implode(' ', array_map(function ($c) {
                    return self::latexToUnicode(trim($c));
                }, explode('&', $row)));
            }
            $joined = implode('; ', $rowTexts);
            $brackets = ['pmatrix' => ['(', ')'], 'bmatrix' => ['[', ']'], 'Bmatrix' => ['{', '}'], 'vmatrix' => ['|', '|'], 'Vmatrix' => ['‖', '‖'], 'cases' => ['{ ', ' }']];
            return isset($brackets[$env]) ? $brackets[$env][0] . $joined . $brackets[$env][1] : $joined;
        }, $s);

        // Fractions and binomials (nested braces supported)
        $s = preg_replace_callback('/\\\\[dt]?frac\s*(' . $braceRe . ')\s*(' . $braceRe . ')/', function ($m) use ($inner) {
            return '(' . $inner($m[1]) . '/' . $inner($m[2]) . ')';
        }, $s);
        $s = preg_replace_callback('/\\\\[dt]?binom\s*(' . $braceRe . ')\s*(' . $braceRe . ')/', function ($m) use ($inner) {
            return 'C(' . $inner($m[1]) . ',' . $inner($m[2]) . ')';
        }, $s);

        // Square roots: \sqrt{x} → √(x), \sqrt[n]{x} → ⁿ√(x)
        $s = preg_replace_callback('/\\\\sqrt\s*(?:\[([^\]]+)\])?\s*(' . $braceRe . ')/', function ($m) use ($inner) {
            return ($m[1] !== '' ? self::latexToUnicode($m[1]) : '') . '√(' . $inner($m[2]) . ')';
        }, $s);
        $s = preg_replace('/\\\\pmod\s*\{([^{}]*)\}/', ' (mod $1)', $s);

        // Number sets and text-like commands: keep their content
        $s = preg_replace_callback('/\\\\mathbb\s*\{([A-Za-z])\}/', function ($m) {
            $sets = ['N' => 'ℕ', 'Z' => 'ℤ', 'Q' => 'ℚ', 'R' => 'ℝ', 'C' => 'ℂ', 'P' => 'ℙ'];
            return $sets[$m[1]] ?? $m[1];
        }, $s);
        $s = preg_replace_callback('/\\\\(?:text|textbf|textit|textrm|texttt|textsf|mathrm|mathbf|mathit|mathsf|mathtt|mathcal|mathbb|mathfrak|boldsymbol|bm|operatorname|mbox|hbox)\s*(' . $braceRe . ')/', function ($m) {
            return substr($m[1], 1, -1);
        }, $s);

        // Accents: \hat{x} → x̂ (a mark after each character)
        $s = preg_replace_callback('/\\\\(' . implode('|', array_keys(self::LATEX_ACCENTS)) . ')(?![a-zA-Z])\s*(' . $braceRe . '|\\\\[a-zA-Z]+|[a-zA-Z0-9])/', function ($m) {
            $body = $m[2][0] === '{' ? substr($m[2], 1, -1) : $m[2];
            $chars = preg_split('//u', self::latexToUnicode($body), -1, PREG_SPLIT_NO_EMPTY);
            return implode('', array_map(function ($c) use ($m) {
                return $c === ' ' ? $c : $c . self::LATEX_ACCENTS[$m[1]];
            }, $chars));
        }, $s);

        // Escaped characters and spacing commands
        $s = str_replace(['\\{', '\\}', '\\|', '\\%', '\\&', '\\#', '\\_', '\\$'], ["\u{E000}", "\u{E001}", '‖', '%', "\u{E002}", '#', "\u{E003}", '$'], $s);
        $s = preg_replace('/\\\\[,;:> ]/', ' ', $s);
        $s = str_replace('\\!', '', $s);

        // Commands as whole words; sizing commands (\left, \big, \displaystyle ...) and unknown ones are dropped
        $s = preg_replace_callback('/\\\\([a-zA-Z]+)/', function ($m) {
            $value = self::LATEX_COMMANDS[$m[1]] ?? '';
            // Function names (\log, \max ...) need spaces around them, as in typeset math
            return preg_match('/^[a-z]/i', $value) ? ' ' . trim($value) . ' ' : $value;
        }, $s);

        // Superscripts and subscripts
        $superMap = ['0'=>'⁰','1'=>'¹','2'=>'²','3'=>'³','4'=>'⁴','5'=>'⁵','6'=>'⁶','7'=>'⁷','8'=>'⁸','9'=>'⁹',
            'n'=>'ⁿ','i'=>'ⁱ','k'=>'ᵏ','m'=>'ᵐ','x'=>'ˣ','y'=>'ʸ','T'=>'ᵀ','+'=>'⁺','-'=>'⁻','('=>'⁽',')'=>'⁾','='=>'⁼','′'=>'′','*'=>'*'];
        $subMap = ['0'=>'₀','1'=>'₁','2'=>'₂','3'=>'₃','4'=>'₄','5'=>'₅','6'=>'₆','7'=>'₇','8'=>'₈','9'=>'₉',
            'a'=>'ₐ','e'=>'ₑ','h'=>'ₕ','i'=>'ᵢ','j'=>'ⱼ','k'=>'ₖ','l'=>'ₗ','m'=>'ₘ','n'=>'ₙ','o'=>'ₒ','p'=>'ₚ',
            'r'=>'ᵣ','s'=>'ₛ','t'=>'ₜ','u'=>'ᵤ','v'=>'ᵥ','x'=>'ₓ','+'=>'₊','-'=>'₋','='=>'₌','('=>'₍',')'=>'₎'];
        $script = function ($body, $map, $marker) {
            $body = trim($body);
            $chars = preg_split('//u', $body, -1, PREG_SPLIT_NO_EMPTY);
            $out = '';
            foreach ($chars as $c) {
                if (!isset($map[$c])) {
                    return $marker . (count($chars) > 1 ? '(' . $body . ')' : $body);
                }
                $out .= $map[$c];
            }
            return $out;
        };
        for ($pass = 0; $pass < 3 && preg_match('/[\^_]\s*\{[^{}]*\}/', $s); $pass++) {
            $s = preg_replace_callback('/\^\s*\{([^{}]*)\}/', function ($m) use ($script, $superMap) {
                return $script($m[1], $superMap, '^');
            }, $s);
            $s = preg_replace_callback('/_\s*\{([^{}]*)\}/', function ($m) use ($script, $subMap) {
                return $script($m[1], $subMap, '_');
            }, $s);
        }
        $s = preg_replace_callback('/\^\s*([^\s{}])/u', function ($m) use ($script, $superMap) {
            return $script($m[1], $superMap, '^');
        }, $s);
        $s = preg_replace_callback('/_\s*([^\s{}])/u', function ($m) use ($script, $subMap) {
            return $script($m[1], $subMap, '_');
        }, $s);

        // Grouping braces and alignment marks are not shown
        $s = str_replace(['{', '}', '&', '~'], ['', '', ' ', ' '], $s);
        $s = str_replace(["\u{E000}", "\u{E001}", "\u{E002}", "\u{E003}"], ['{', '}', '&', '_'], $s);
        $s = preg_replace('/\s+/u', ' ', trim($s));
        $s = preg_replace('/([(\[⌊⌈]) /u', '$1', $s);
        $s = preg_replace('/ ([)\],⌋⌉])/u', '$1', $s);

        return $s;
    }

    /**
     * Load an image from file based on type.
     */
    private function loadImage(string $path, int $type)
    {
        switch ($type) {
            case IMAGETYPE_PNG:
                return imagecreatefrompng($path);
            case IMAGETYPE_JPEG:
                return imagecreatefromjpeg($path);
            case IMAGETYPE_GIF:
                return imagecreatefromgif($path);
            default:
                return null;
        }
    }

    /**
     * Generate a visually rich quote image for Instagram.
     * Features: gradient background, decorative quote marks, centered quote,
     * attribution line, and site branding (logo + title) at the bottom.
     *
     * @param string $quoteText Full quote text (may include attribution and hashtags)
     * @return string|null Public URL of the generated image, or null on failure
     */
    public function generateQuoteImage(string $quoteText): ?string
    {
        // Try HTML template rendering via wkhtmltoimage first
        $htmlResult = $this->generateQuoteFromHtml($quoteText);
        if ($htmlResult !== null) {
            return $htmlResult;
        }

        // Fallback to GD rendering
        return $this->generateQuoteImageGd($quoteText);
    }

    private function generateQuoteFromHtml(string $quoteText): ?string
    {
        $common = $this->getCommonPlaceholders();

        // Parse quote text
        $rawQuote = html_entity_decode(strip_tags($quoteText), ENT_QUOTES, 'UTF-8');
        $hashtags = '';
        if (preg_match('/\s*((?:#\w+\s*){1,})\s*$/', $rawQuote, $m)) {
            $hashtags = trim($m[1]);
            $rawQuote = trim(substr($rawQuote, 0, -strlen($m[0])));
        }
        $attribution = '';
        if (preg_match('/\s*[—–\-]\s*(.{3,80})$/u', $rawQuote, $m)) {
            $attribution = '— ' . htmlspecialchars(trim($m[1]), ENT_QUOTES, 'UTF-8');
            $rawQuote = trim(substr($rawQuote, 0, -strlen($m[0])));
        }
        $rawQuote = preg_replace('/^[\s"\'\x{201C}\x{201D}\x{2018}\x{2019}]+/u', '', $rawQuote);
        $rawQuote = preg_replace('/[\s"\'\x{201C}\x{201D}\x{2018}\x{2019}]+$/u', '', $rawQuote);

        $html = $this->buildFromTemplate(
            SmpConstants::OPT_QUOTE_TEMPLATE,
            SmpConstants::OPT_QUOTE_CSS_LIGHT,
            SmpConstants::OPT_QUOTE_CSS_DARK,
            $this->getDefaultQuoteTemplate(),
            $this->getDefaultQuoteCss(),
            $this->getDefaultQuoteCssDark(),
            [
                '{{LOGO}}' => $common['logo'],
                '{{SITE_NAME}}' => $common['siteName'],
                '{{SITE_URL}}' => $common['siteUrl'],
                '{{QUOTE}}' => htmlspecialchars($rawQuote, ENT_QUOTES, 'UTF-8'),
                '{{ATTRIBUTION}}' => $attribution,
                '{{HASHTAGS}}' => htmlspecialchars($hashtags, ENT_QUOTES, 'UTF-8'),
            ]
        );

        $quoteLength = mb_strlen($rawQuote);
        $quoteFontSize = $quoteLength <= 120 ? 50 : ($quoteLength <= 220 ? 44 : ($quoteLength <= 320 ? 38 : 32));
        $readabilityCss = '<style>.quote-body{font-size:' . $quoteFontSize . 'px!important;line-height:1.35!important}.attribution{font-size:26px!important}</style>';
        $html = str_replace('</head>', $readabilityCss . '</head>', $html);

        return $this->renderHtmlToImage($html, 'smp_quote');
    }

    private function generateQuoteImageGd(string $quoteText): ?string
    {
        if (!extension_loaded('gd')) {
            return null;
        }

        $w = $this->width;
        $h = $this->height;

        $img = imagecreatetruecolor($w, $h);
        if (!$img) {
            return null;
        }

        // --- Gradient background (deep purple → dark blue) ---
        $topR = 42;  $topG = 17;  $topB = 82;   // #2a1152
        $botR = 13;  $botG = 27;  $botB = 62;    // #0d1b3e
        for ($y = 0; $y < $h; $y++) {
            $ratio = $y / max($h - 1, 1);
            $r = (int)($topR + ($botR - $topR) * $ratio);
            $g = (int)($topG + ($botG - $topG) * $ratio);
            $b = (int)($topB + ($botB - $topB) * $ratio);
            $lineCol = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $w - 1, $y, $lineCol);
        }

        // --- Subtle decorative overlay circles ---
        $circleCol = imagecolorallocatealpha($img, 255, 255, 255, 120);
        imagefilledellipse($img, (int)($w * 0.85), (int)($h * 0.15), 300, 300, $circleCol);
        imagefilledellipse($img, (int)($w * 0.10), (int)($h * 0.80), 200, 200, $circleCol);

        $padding = 80;
        $innerW = $w - 2 * $padding;
        $yOffset = $padding;

        // --- Fonts ---
        $fontRegular = $this->fontPath;
        $fontBold = str_replace('DejaVuSans.ttf', 'DejaVuSans-Bold.ttf', $this->fontPath);
        if (!file_exists($fontBold)) {
            $fontBold = $fontRegular;
        }
        $fontSerif = str_replace('DejaVuSans.ttf', 'DejaVuSerif.ttf', $this->fontPath);
        if (!file_exists($fontSerif)) {
            $fontSerif = $fontRegular;
        }
        $fontSerifBold = str_replace('DejaVuSans.ttf', 'DejaVuSerif-Bold.ttf', $this->fontPath);
        if (!file_exists($fontSerifBold)) {
            $fontSerifBold = $fontSerif;
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $lightGray = imagecolorallocate($img, 200, 200, 220);
        $accent = imagecolorallocate($img, 199, 146, 234);  // soft lavender accent

        // --- "QUOTE OF THE DAY" header ---
        $headerSize = 16;
        $headerText = 'QUOTE OF THE DAY';
        $headerBox = imagettfbbox($headerSize, 0, $fontBold, $headerText);
        $headerW = abs($headerBox[2] - $headerBox[0]);
        $headerX = ($w - $headerW) / 2;
        imagettftext($img, $headerSize, 0, (int)$headerX, $yOffset + $headerSize, $accent, $fontBold, $headerText);
        $yOffset += $headerSize + 10;

        // Draw a small accent line under header
        $lineHalfW = 40;
        $lineY = $yOffset;
        imageline($img, (int)(($w - $lineHalfW * 2) / 2), $lineY, (int)(($w + $lineHalfW * 2) / 2), $lineY, $accent);
        $yOffset += 35;

        // --- Parse quote: separate body, attribution, and hashtags ---
        $rawQuote = html_entity_decode(strip_tags($quoteText), ENT_QUOTES, 'UTF-8');

        // Extract hashtags (everything starting with #word at end)
        $hashtags = '';
        if (preg_match('/\s*((?:#\w+\s*){1,})\s*$/', $rawQuote, $m)) {
            $hashtags = trim($m[1]);
            $rawQuote = trim(substr($rawQuote, 0, -strlen($m[0])));
        }

        // Extract attribution: look for — or - followed by name at end
        $attribution = '';
        if (preg_match('/\s*[—–\-]\s*(.{3,80})$/u', $rawQuote, $m)) {
            $attribution = trim($m[1]);
            $rawQuote = trim(substr($rawQuote, 0, -strlen($m[0])));
        }

        // Clean up surrounding quotes (plain and Unicode smart quotes)
        // Remove all leading/trailing quote characters — the image adds decorative ones
        $rawQuote = preg_replace('/^[\s"\'\x{201C}\x{201D}\x{2018}\x{2019}\x{00AB}\x{00BB}]+/u', '', $rawQuote);
        $rawQuote = preg_replace('/[\s"\'\x{201C}\x{201D}\x{2018}\x{2019}\x{00AB}\x{00BB}]+$/u', '', $rawQuote);
        $rawQuote = trim($rawQuote);

        // --- Large opening quotation mark ---
        $quoteMarkSize = 90;
        $quoteMarkText = "\xe2\x80\x9c"; // left double quotation mark "
        $qmBox = imagettfbbox($quoteMarkSize, 0, $fontSerifBold, $quoteMarkText);
        $qmW = abs($qmBox[2] - $qmBox[0]);
        imagettftext($img, $quoteMarkSize, 0, (int)(($w - $qmW) / 2), $yOffset + $quoteMarkSize - 20, $accent, $fontSerifBold, $quoteMarkText);
        $yOffset += $quoteMarkSize + 10;

        // --- Quote body text (centered, white, serif) ---
        $quoteLen = mb_strlen($rawQuote);
        $quoteFontSize = $quoteLen <= 120 ? 50 : ($quoteLen <= 220 ? 44 : ($quoteLen <= 320 ? 38 : 32));

        $wrappedQuote = $this->wrapText($rawQuote, $quoteFontSize, $innerW);
        $lineHeight = $quoteFontSize + 12;
        $totalQuoteH = count($wrappedQuote) * $lineHeight;

        // Calculate vertical centering of quote in available space
        $bottomReserved = 200; // space for attribution + branding
        $availH = $h - $yOffset - $bottomReserved;
        if ($totalQuoteH < $availH) {
            $yOffset += (int)(($availH - $totalQuoteH) / 2);
        }

        foreach ($wrappedQuote as $line) {
            if ($yOffset > $h - $bottomReserved) {
                imagettftext($img, $quoteFontSize, 0, $padding, $yOffset + $quoteFontSize, $white, $fontSerif, '...');
                $yOffset += $lineHeight;
                break;
            }
            // Center each line
            $bbox = imagettfbbox($quoteFontSize, 0, $fontSerif, $line);
            $lineW = abs($bbox[2] - $bbox[0]);
            $lineX = ($w - $lineW) / 2;
            imagettftext($img, $quoteFontSize, 0, (int)$lineX, $yOffset + $quoteFontSize, $white, $fontSerif, $line);
            $yOffset += $lineHeight;
        }

        // --- Closing quotation mark ---
        $closeMarkSize = 50;
        $closeMarkText = "\xe2\x80\x9d"; // right double quotation mark "
        $cmBox = imagettfbbox($closeMarkSize, 0, $fontSerifBold, $closeMarkText);
        $cmW = abs($cmBox[2] - $cmBox[0]);
        $yOffset += 5;
        imagettftext($img, $closeMarkSize, 0, (int)(($w + $innerW / 2 - $cmW) / 2), $yOffset + $closeMarkSize - 15, $accent, $fontSerifBold, $closeMarkText);
        $yOffset += $closeMarkSize;

        // --- Attribution ---
        if (!empty($attribution)) {
            $attrSize = max(22, $quoteFontSize - 16);
            $attrText = "\xe2\x80\x94 " . $attribution; // — dash
            $attrBox = imagettfbbox($attrSize, 0, $fontRegular, $attrText);
            $attrW = abs($attrBox[2] - $attrBox[0]);
            $attrX = ($w - $attrW) / 2;
            $attrY = min($yOffset + 10, $h - 140);
            imagettftext($img, $attrSize, 0, (int)$attrX, (int)($attrY + $attrSize), $lightGray, $fontRegular, $attrText);
        }

        // --- Bottom branding strip ---
        $this->drawBranding($img, $w, $h, $padding, $fontBold, $white);

        // --- Hashtags in small text at very bottom ---
        if (!empty($hashtags)) {
            $hashSize = 12;
            $hashBox = imagettfbbox($hashSize, 0, $fontRegular, $hashtags);
            $hashW = abs($hashBox[2] - $hashBox[0]);
            $hashX = ($w - $hashW) / 2;
            $hashY = $h - 20;
            $hashCol = imagecolorallocatealpha($img, 199, 146, 234, 40);
            imagettftext($img, $hashSize, 0, (int)max($padding, $hashX), $hashY, $hashCol, $fontRegular, $hashtags);
        }

        // --- Save image ---
        return $this->saveImage($img, 'smp_quote_' . date('Ymd') . '_' . uniqid());
    }

    /**
     * Generate a visually rich exam announcement image for Instagram.
     * Features: gradient background (teal-blue), exam icon, bold title, site branding.
     *
     * @param string $title Exam title
     * @param int|null $postId Post ID for unique filename
     * @return string|null Public URL of the generated image, or null on failure
     */
    public function generateExamImage(string $title, ?int $postId = null, array $details = []): ?string
    {
        // Try HTML template rendering via wkhtmltoimage first
        $htmlResult = $this->generateExamFromHtml($title, $postId, $details);
        if ($htmlResult !== null) {
            return $htmlResult;
        }

        // Fallback to GD rendering
        return $this->generateExamImageGd($title, $postId);
    }

    private function generateExamFromHtml(string $title, ?int $postId = null, array $details = []): ?string
    {
        $common = $this->getCommonPlaceholders();
        $titleClean = htmlspecialchars(html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
        $hook = htmlspecialchars($details['hook'] ?? '', ENT_QUOTES, 'UTF-8');
        $kickers = self::examKickers();
        $kicker = htmlspecialchars($details['kicker'] ?? $kickers[array_rand($kickers)], ENT_QUOTES, 'UTF-8');

        // Rotate palettes (light style, no custom CSS) so consecutive exam images look different
        $defaultCssLight = self::getDefaultExamCss();
        if ((qa_opt(SmpConstants::OPT_IMAGE_STYLE) ?: 'light') !== 'dark' && trim(qa_opt(SmpConstants::OPT_EXAM_CSS_LIGHT) ?? '') === '') {
            $palettes = self::examPalettes();
            $choices = array_values(array_diff(array_keys($palettes), [(int)qa_opt(SmpConstants::OPT_EXAM_PALETTE_LAST)]));
            $idx = $choices[array_rand($choices)];
            qa_opt(SmpConstants::OPT_EXAM_PALETTE_LAST, $idx);
            $defaultCssLight = self::buildExamCss(...$palettes[$idx]);
        }

        $html = $this->buildFromTemplate(
            SmpConstants::OPT_EXAM_TEMPLATE,
            SmpConstants::OPT_EXAM_CSS_LIGHT,
            SmpConstants::OPT_EXAM_CSS_DARK,
            self::getDefaultExamTemplate(),
            $defaultCssLight,
            self::getDefaultExamCssDark(),
            [
                '{{LOGO}}' => $common['logo'],
                '{{SITE_NAME}}' => $common['siteName'],
                '{{SITE_URL}}' => $common['siteUrl'],
                '{{TITLE}}' => $titleClean,
                '{{HOOK}}' => $hook,
                '{{KICKER}}' => $kicker,
                '{{STATS}}' => self::buildExamStatsHtml($details),
            ]
        );

        return $this->renderHtmlToImage($html, 'smp_exam_' . ($postId ?: uniqid()));
    }

    private function generateExamImageGd(string $title, ?int $postId = null): ?string
    {
        if (!extension_loaded('gd')) {
            return null;
        }

        $w = $this->width;
        $h = $this->height;

        $img = imagecreatetruecolor($w, $h);
        if (!$img) {
            return null;
        }

        // --- Gradient background (dark teal → deep blue) ---
        $topR = 0;   $topG = 77;  $topB = 64;    // #004d40
        $botR = 13;  $botG = 71;  $botB = 161;    // #0d47a1
        for ($y = 0; $y < $h; $y++) {
            $ratio = $y / max($h - 1, 1);
            $r = (int)($topR + ($botR - $topR) * $ratio);
            $g = (int)($topG + ($botG - $topG) * $ratio);
            $b = (int)($topB + ($botB - $topB) * $ratio);
            $lineCol = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $w - 1, $y, $lineCol);
        }

        // --- Decorative geometric elements ---
        $circleCol = imagecolorallocatealpha($img, 255, 255, 255, 118);
        imagefilledellipse($img, (int)($w * 0.90), (int)($h * 0.10), 250, 250, $circleCol);
        imagefilledellipse($img, (int)($w * 0.05), (int)($h * 0.90), 180, 180, $circleCol);

        // Accent bar at top
        $accentCol = imagecolorallocate($img, 0, 200, 170); // teal accent
        imagefilledrectangle($img, 0, 0, $w - 1, 8, $accentCol);

        $padding = 80;
        $innerW = $w - 2 * $padding;
        $yOffset = 60;

        // --- Fonts ---
        $fontRegular = $this->fontPath;
        $fontBold = str_replace('DejaVuSans.ttf', 'DejaVuSans-Bold.ttf', $this->fontPath);
        if (!file_exists($fontBold)) {
            $fontBold = $fontRegular;
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $lightGray = imagecolorallocate($img, 180, 200, 220);
        $accent = imagecolorallocate($img, 0, 230, 190); // bright teal

        // --- Exam icon (pencil/paper symbol using text) ---
        $iconSize = 60;
        $iconText = "\xe2\x9c\x8f"; // pencil ✏
        $iconBox = imagettfbbox($iconSize, 0, $fontRegular, $iconText);
        $iconW = abs($iconBox[2] - $iconBox[0]);
        imagettftext($img, $iconSize, 0, (int)(($w - $iconW) / 2), $yOffset + $iconSize, $accent, $fontRegular, $iconText);
        $yOffset += $iconSize + 30;

        // --- "NEW EXAM" badge ---
        $badgeSize = 20;
        $badgeText = 'NEW EXAM';
        $badgeBox = imagettfbbox($badgeSize, 0, $fontBold, $badgeText);
        $badgeW = abs($badgeBox[2] - $badgeBox[0]);
        $badgeH = abs($badgeBox[7] - $badgeBox[1]);
        $badgePadX = 25;
        $badgePadY = 12;
        $badgeX = (int)(($w - $badgeW - 2 * $badgePadX) / 2);
        // Badge background pill
        $pillCol = imagecolorallocatealpha($img, 0, 200, 170, 40);
        imagefilledrectangle($img, $badgeX, $yOffset, $badgeX + $badgeW + 2 * $badgePadX, $yOffset + $badgeH + 2 * $badgePadY, $pillCol);
        imagettftext($img, $badgeSize, 0, $badgeX + $badgePadX, $yOffset + $badgePadY + $badgeSize, $white, $fontBold, $badgeText);
        $yOffset += $badgeH + 2 * $badgePadY + 40;

        // --- Exam title (centered, large, bold, white) ---
        $title = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        $titleSize = $this->fontSize + 8;
        $titleLen = mb_strlen($title);
        if ($titleLen > 100) {
            $titleSize = max(24, $this->fontSize);
        } elseif ($titleLen > 60) {
            $titleSize = $this->fontSize + 4;
        }

        $wrappedTitle = $this->wrapText($title, $titleSize, $innerW);
        $titleLineH = $titleSize + 14;
        $totalTitleH = count($wrappedTitle) * $titleLineH;

        // Center title vertically in available space
        $bottomReserved = 180;
        $availH = $h - $yOffset - $bottomReserved;
        if ($totalTitleH < $availH) {
            $yOffset += (int)(($availH - $totalTitleH) / 2);
        }

        foreach ($wrappedTitle as $line) {
            if ($yOffset > $h - $bottomReserved) break;
            $bbox = imagettfbbox($titleSize, 0, $fontBold, $line);
            $lineW = abs($bbox[2] - $bbox[0]);
            $lineX = ($w - $lineW) / 2;
            imagettftext($img, $titleSize, 0, (int)$lineX, $yOffset + $titleSize, $white, $fontBold, $line);
            $yOffset += $titleLineH;
        }

        // --- Decorative accent line ---
        $lineY = $h - $bottomReserved + 20;
        $lineHalfW = 50;
        imageline($img, (int)(($w - $lineHalfW * 2) / 2), $lineY, (int)(($w + $lineHalfW * 2) / 2), $lineY, $accent);

        // --- Bottom branding ---
        $this->drawBranding($img, $w, $h, $padding, $fontBold, $white);

        // --- Save ---
        return $this->saveImage($img, 'smp_exam_' . ($postId ?: uniqid()) . '_' . time());
    }

    /**
     * Generate a visually rich job posting image for Instagram.
     * Features: gradient background (warm orange-red), briefcase icon, bold title, site branding.
     *
     * @param string $title Job title
     * @param int|null $postId Post ID for unique filename
     * @return string|null Public URL of the generated image, or null on failure
     */
    public function generateJobImage(string $title, ?int $postId = null): ?string
    {
        // Try HTML template rendering via wkhtmltoimage first
        $htmlResult = $this->generateJobFromHtml($title, $postId);
        if ($htmlResult !== null) {
            return $htmlResult;
        }

        // Fallback to GD rendering
        return $this->generateJobImageGd($title, $postId);
    }

    private function generateJobFromHtml(string $title, ?int $postId = null): ?string
    {
        $common = $this->getCommonPlaceholders();
        $titleClean = htmlspecialchars(html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

        $html = $this->buildFromTemplate(
            SmpConstants::OPT_JOB_TEMPLATE,
            SmpConstants::OPT_JOB_CSS_LIGHT,
            SmpConstants::OPT_JOB_CSS_DARK,
            $this->getDefaultJobTemplate(),
            $this->getDefaultJobCss(),
            $this->getDefaultJobCssDark(),
            [
                '{{LOGO}}' => $common['logo'],
                '{{SITE_NAME}}' => $common['siteName'],
                '{{SITE_URL}}' => $common['siteUrl'],
                '{{TITLE}}' => $titleClean,
            ]
        );

        return $this->renderHtmlToImage($html, 'smp_job_' . ($postId ?: uniqid()));
    }

    private function generateJobImageGd(string $title, ?int $postId = null): ?string
    {
        if (!extension_loaded('gd')) {
            return null;
        }

        $w = $this->width;
        $h = $this->height;

        $img = imagecreatetruecolor($w, $h);
        if (!$img) {
            return null;
        }

        // --- Gradient background (warm dark red → deep indigo) ---
        $topR = 136; $topG = 14;  $topB = 79;    // #880e4f
        $botR = 49;  $botG = 27;  $botB = 146;    // #311b92
        for ($y = 0; $y < $h; $y++) {
            $ratio = $y / max($h - 1, 1);
            $r = (int)($topR + ($botR - $topR) * $ratio);
            $g = (int)($topG + ($botG - $topG) * $ratio);
            $b = (int)($topB + ($botB - $topB) * $ratio);
            $lineCol = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $w - 1, $y, $lineCol);
        }

        // --- Decorative elements ---
        $circleCol = imagecolorallocatealpha($img, 255, 255, 255, 118);
        imagefilledellipse($img, (int)($w * 0.88), (int)($h * 0.12), 280, 280, $circleCol);
        imagefilledellipse($img, (int)($w * 0.08), (int)($h * 0.85), 200, 200, $circleCol);

        // Accent bar at top
        $accentCol = imagecolorallocate($img, 255, 167, 38); // orange accent
        imagefilledrectangle($img, 0, 0, $w - 1, 8, $accentCol);

        $padding = 80;
        $innerW = $w - 2 * $padding;
        $yOffset = 60;

        // --- Fonts ---
        $fontRegular = $this->fontPath;
        $fontBold = str_replace('DejaVuSans.ttf', 'DejaVuSans-Bold.ttf', $this->fontPath);
        if (!file_exists($fontBold)) {
            $fontBold = $fontRegular;
        }

        $white = imagecolorallocate($img, 255, 255, 255);
        $lightGray = imagecolorallocate($img, 220, 200, 220);
        $accent = imagecolorallocate($img, 255, 183, 77); // warm amber

        // --- Briefcase icon ---
        $iconSize = 60;
        $iconText = "\xf0\x9f\x92\xbc"; // briefcase 💼
        // Fallback to a simple text icon if emoji not supported
        $iconBox = @imagettfbbox($iconSize, 0, $fontRegular, $iconText);
        if ($iconBox === false) {
            $iconText = "\xe2\x98\x85"; // star ★
            $iconBox = imagettfbbox($iconSize, 0, $fontRegular, $iconText);
        }
        $iconW = abs($iconBox[2] - $iconBox[0]);
        imagettftext($img, $iconSize, 0, (int)(($w - $iconW) / 2), $yOffset + $iconSize, $accent, $fontRegular, $iconText);
        $yOffset += $iconSize + 30;

        // --- "JOB OPENING" badge ---
        $badgeSize = 20;
        $badgeText = 'JOB OPENING';
        $badgeBox = imagettfbbox($badgeSize, 0, $fontBold, $badgeText);
        $badgeW = abs($badgeBox[2] - $badgeBox[0]);
        $badgeH = abs($badgeBox[7] - $badgeBox[1]);
        $badgePadX = 25;
        $badgePadY = 12;
        $badgeX = (int)(($w - $badgeW - 2 * $badgePadX) / 2);
        $pillCol = imagecolorallocatealpha($img, 255, 167, 38, 40);
        imagefilledrectangle($img, $badgeX, $yOffset, $badgeX + $badgeW + 2 * $badgePadX, $yOffset + $badgeH + 2 * $badgePadY, $pillCol);
        imagettftext($img, $badgeSize, 0, $badgeX + $badgePadX, $yOffset + $badgePadY + $badgeSize, $white, $fontBold, $badgeText);
        $yOffset += $badgeH + 2 * $badgePadY + 40;

        // --- Job title (centered, large, bold, white) ---
        $title = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
        $titleSize = $this->fontSize + 8;
        $titleLen = mb_strlen($title);
        if ($titleLen > 100) {
            $titleSize = max(24, $this->fontSize);
        } elseif ($titleLen > 60) {
            $titleSize = $this->fontSize + 4;
        }

        $wrappedTitle = $this->wrapText($title, $titleSize, $innerW);
        $titleLineH = $titleSize + 14;
        $totalTitleH = count($wrappedTitle) * $titleLineH;

        // Center title vertically
        $bottomReserved = 180;
        $availH = $h - $yOffset - $bottomReserved;
        if ($totalTitleH < $availH) {
            $yOffset += (int)(($availH - $totalTitleH) / 2);
        }

        foreach ($wrappedTitle as $line) {
            if ($yOffset > $h - $bottomReserved) break;
            $bbox = imagettfbbox($titleSize, 0, $fontBold, $line);
            $lineW = abs($bbox[2] - $bbox[0]);
            $lineX = ($w - $lineW) / 2;
            imagettftext($img, $titleSize, 0, (int)$lineX, $yOffset + $titleSize, $white, $fontBold, $line);
            $yOffset += $titleLineH;
        }

        // --- "APPLY NOW" call to action ---
        $ctaY = $h - $bottomReserved + 15;
        $ctaSize = 18;
        $ctaText = 'APPLY NOW';
        $ctaBox = imagettfbbox($ctaSize, 0, $fontBold, $ctaText);
        $ctaW = abs($ctaBox[2] - $ctaBox[0]);
        $ctaH = abs($ctaBox[7] - $ctaBox[1]);
        $ctaPadX = 30;
        $ctaPadY = 10;
        $ctaX = (int)(($w - $ctaW - 2 * $ctaPadX) / 2);
        // CTA button background
        imagefilledrectangle($img, $ctaX, $ctaY, $ctaX + $ctaW + 2 * $ctaPadX, $ctaY + $ctaH + 2 * $ctaPadY, $accentCol);
        $ctaTextCol = imagecolorallocate($img, 50, 20, 60);
        imagettftext($img, $ctaSize, 0, $ctaX + $ctaPadX, $ctaY + $ctaPadY + $ctaSize, $ctaTextCol, $fontBold, $ctaText);

        // --- Bottom branding ---
        $this->drawBranding($img, $w, $h, $padding, $fontBold, $white);

        // --- Save ---
        return $this->saveImage($img, 'smp_job_' . ($postId ?: uniqid()) . '_' . time());
    }

    /**
     * Draw site branding (logo + site name) centered at the bottom of an image.
     */
    private function drawBranding($img, int $w, int $h, int $padding, string $fontBold, $white): void
    {
        $brandY = $h - 90;
        $sepCol = imagecolorallocatealpha($img, 255, 255, 255, 100);
        imageline($img, $padding, $brandY, $w - $padding, $brandY, $sepCol);
        $brandY += 20;

        $siteName = qa_opt('site_title') ?: qa_opt('site_name') ?: '';
        $brandFontSize = 18;
        $brandX = $padding;

        if ($this->logoUrl && file_exists($this->logoUrl)) {
            $logoInfo = getimagesize($this->logoUrl);
            if ($logoInfo) {
                $logo = $this->loadImage($this->logoUrl, $logoInfo[2]);
                if ($logo) {
                    $logoW = $logoInfo[0];
                    $logoH = $logoInfo[1];
                    $maxLogoH = 40;
                    if ($logoH > $maxLogoH) {
                        $ratio = $maxLogoH / $logoH;
                        $logoW = (int)($logoW * $ratio);
                        $logoH = $maxLogoH;
                    }
                    $siteNameBox = imagettfbbox($brandFontSize, 0, $fontBold, $siteName);
                    $siteNameW = !empty($siteName) ? abs($siteNameBox[2] - $siteNameBox[0]) : 0;
                    $gap = !empty($siteName) ? 15 : 0;
                    $totalBrandW = $logoW + $gap + $siteNameW;
                    $brandX = (int)(($w - $totalBrandW) / 2);

                    $logoY = $brandY + (int)(($brandFontSize - $logoH) / 2);
                    $logoBg = imagecolorallocatealpha($img, 255, 255, 255, 10);
                    $this->drawRoundedRect(
                        $img,
                        $brandX - 10,
                        $logoY - 6,
                        $brandX + $logoW + 10,
                        $logoY + $logoH + 6,
                        8,
                        $logoBg
                    );
                    imagecopyresampled($img, $logo, $brandX, $logoY, 0, 0, $logoW, $logoH, $logoInfo[0], $logoInfo[1]);
                    imagedestroy($logo);
                    $brandX += $logoW + $gap;
                }
            }
        } else {
            if (!empty($siteName)) {
                $siteBox = imagettfbbox($brandFontSize, 0, $fontBold, $siteName);
                $siteNameW = abs($siteBox[2] - $siteBox[0]);
                $brandX = (int)(($w - $siteNameW) / 2);
            }
        }

        if (!empty($siteName)) {
            imagettftext($img, $brandFontSize, 0, $brandX, $brandY + $brandFontSize, $white, $fontBold, $siteName);
        }
    }

    /**
     * Save an image to the smp-images upload directory and return its public URL.
     */
    private function saveImage($img, string $filenameBase): ?string
    {
        $uploadDir = QA_BASE_DIR . 'qa-uploads/smp-images/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = $filenameBase . '.png';
        $filepath = $uploadDir . $filename;

        imagesavealpha($img, true);
        imagepng($img, $filepath, 8);
        imagedestroy($img);

        if (!file_exists($filepath)) {
            return null;
        }

        $siteUrl = rtrim(qa_opt('site_url'), '/');
        return $siteUrl . '/qa-uploads/smp-images/' . $filename;
    }

    /**
     * Add -webkit- prefixed gradient declarations for wkhtmltoimage (older WebKit engine).
     * Duplicates each background:linear-gradient(...) as background:-webkit-linear-gradient(...) before it.
     */
    private function addWebkitGradients(string $html): string
    {
        return preg_replace_callback(
            '/(background\s*:\s*)(linear-gradient\([^)]+\))/i',
            function ($m) {
                return 'background:-webkit-' . $m[2] . ';' . $m[1] . $m[2];
            },
            $html
        );
    }

    /**
     * Convert hex color string to RGB array.
     */
    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
            return [255, 255, 255];
        }
        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
