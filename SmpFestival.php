<?php

/**
 * Festival greetings: on configured festival days, posts a greeting image to the site's
 * festival channels and shows a banner on the home page.
 *
 * Dates come from festivals.txt, overridable via the smp_festival_dates option on the main
 * site. Festival artwork is AI-generated once per festival and year, shared by all network
 * sites, and each site renders its own branded post image and home page banner from it.
 */
class SmpFestival
{
    const OPT_ENABLED = 'smp_festival_enabled';
    const OPT_HOUR = 'smp_festival_hour';
    const OPT_LAST_RUN = 'smp_festival_last_run';
    const OPT_DATE_OVERRIDES = 'smp_festival_dates';
    const DEFAULT_HOUR = 1;

    // Shared art prompt rules: the template adds all text, and religious figures are avoided.
    const ART_RULES = ' Tasteful, vibrant, high-quality digital illustration with a warm, celebratory mood.'
        . ' Absolutely no text, letters, numbers, words, logos, flags with emblems, or watermarks.'
        . ' Keep the bottom third of the image calm and less detailed so a greeting can be placed over it.';

    private string $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/') . '/';
    }

    public static function festivals(): array
    {
        return [
            'new-year' => ['name' => 'New Year', 'greeting' => 'Happy New Year!', 'emoji' => '🎉',
                'message' => 'Wishing you a year of steady progress, good health and great results.',
                'hashtags' => '#HappyNewYear',
                'art' => 'Night sky full of colourful fireworks over a softly lit Indian city skyline, confetti and sparkles.'],
            'pongal' => ['name' => 'Pongal and Makar Sankranti', 'greeting' => 'Happy Pongal and Makar Sankranti!', 'emoji' => '🌾',
                'message' => 'May this harvest festival bring you abundance, warmth and a fresh start.',
                'hashtags' => '#HappyPongal #MakarSankranti',
                'art' => 'Harvest festival scene: a decorated clay pot overflowing with sweet pongal, sugarcane stalks, turmeric plants, colourful kolam, kites in a bright morning sky with a rising sun.'],
            'republic-day' => ['name' => 'Republic Day', 'greeting' => 'Happy Republic Day!', 'emoji' => '🇮🇳',
                'message' => 'Celebrating the Constitution of India and the values that unite us.',
                'hashtags' => '#RepublicDay #India',
                'art' => 'India Gate at dawn framed by flowing saffron, white and green ribbons, marigold garlands and balloons in tricolour shades, a festive parade atmosphere.'],
            'eid-al-fitr' => ['name' => 'Eid al-Fitr', 'greeting' => 'Eid Mubarak!', 'emoji' => '🌙',
                'message' => 'May this Eid bring peace, joy and blessings to you and your family.',
                'hashtags' => '#EidMubarak #EidAlFitr',
                'art' => 'Elegant crescent moon and stars over a softly glowing mosque silhouette, ornate hanging lanterns, dates and sweets on a decorated tray, deep teal and gold palette.'],
            'holi' => ['name' => 'Holi', 'greeting' => 'Happy Holi!', 'emoji' => '🎨',
                'message' => 'May your life be as colourful and joyful as the festival of colours.',
                'hashtags' => '#HappyHoli #FestivalOfColours',
                'art' => 'Bursts of vibrant coloured powder (gulal) in pink, yellow, green and blue clouds, bowls of colour, water balloons and pichkaris, joyful spring atmosphere.'],
            'ugadi' => ['name' => 'Ugadi and Gudi Padwa', 'greeting' => 'Happy Ugadi and Gudi Padwa!', 'emoji' => '🌸',
                'message' => 'Wishing you a sweet, prosperous and successful new year ahead.',
                'hashtags' => '#HappyUgadi #GudiPadwa',
                'art' => 'Traditional new year decorations: a gudi with bright silk cloth and neem leaves, mango leaf toran on a doorway, colourful rangoli, a bowl of ugadi pachadi, spring flowers.'],
            'vishu' => ['name' => 'Vishu', 'greeting' => 'Happy Vishu!', 'emoji' => '🌼',
                'message' => 'May the new year bring you prosperity and bright beginnings.',
                'hashtags' => '#HappyVishu',
                'art' => 'Vishukkani arrangement: golden konna (cassia fistula) flowers, a brass uruli with golden cucumber, fruits, a lit nilavilakku lamp and gold coins, warm golden light.'],
            'ram-navami' => ['name' => 'Ram Navami', 'greeting' => 'Happy Ram Navami!', 'emoji' => '🏹',
                'message' => 'May this auspicious day fill your life with courage, truth and righteousness.',
                'hashtags' => '#RamNavami',
                'art' => 'Symbolic Ram Navami scene without any human or divine figures: an ornate bow and arrow, saffron flags, a temple gopuram at sunrise, marigold garlands and diyas.'],
            'independence-day' => ['name' => 'Independence Day', 'greeting' => 'Happy Independence Day!', 'emoji' => '🇮🇳',
                'message' => 'Celebrating the freedom we cherish and the future we build together.',
                'hashtags' => '#IndependenceDay #India',
                'art' => 'Red Fort at sunrise with kites in a bright sky, flowing saffron, white and green ribbons, marigold flowers and doves, festive patriotic mood.'],
            'raksha-bandhan' => ['name' => 'Raksha Bandhan', 'greeting' => 'Happy Raksha Bandhan!', 'emoji' => '🧵',
                'message' => 'Celebrating the bond of love, care and protection between siblings.',
                'hashtags' => '#RakshaBandhan #HappyRakhi',
                'art' => 'Beautiful decorated rakhis on a festive thali with roli, rice, a small diya and sweets, soft pink and gold background with flowers.'],
            'ganesh-chaturthi' => ['name' => 'Ganesh Chaturthi', 'greeting' => 'Happy Ganesh Chaturthi!', 'emoji' => '🌺',
                'message' => 'May Lord Ganesha remove all obstacles from your path to success.',
                'hashtags' => '#GaneshChaturthi #GanpatiBappaMorya',
                'art' => 'Festive Ganesh Chaturthi decorations: a beautifully decorated pandal with marigold garlands, plates of modak sweets, durva grass, hibiscus flowers, diyas and soft golden light, with a gentle stylised elephant-head motif.'],
            'onam' => ['name' => 'Onam', 'greeting' => 'Happy Onam!', 'emoji' => '🌼',
                'message' => 'Wishing you prosperity, happiness and togetherness this Onam.',
                'hashtags' => '#HappyOnam',
                'art' => 'Kerala Onam scene: a colourful pookalam flower carpet, a traditional sadya on a banana leaf, a snake boat race on backwaters, coconut palms and a lit nilavilakku.'],
            'gandhi-jayanti' => ['name' => 'Gandhi Jayanti', 'greeting' => 'Remembering Mahatma Gandhi', 'emoji' => '🕊️',
                'message' => 'On Gandhi Jayanti, we remember the ideals of truth, non-violence and simple living.',
                'hashtags' => '#GandhiJayanti',
                'art' => 'Symbolic tribute without any human figure: a wooden charkha (spinning wheel), round spectacles, a pair of sandals and a walking stick, khadi cloth, white doves, soft sunrise light.'],
            'durga-puja' => ['name' => 'Durga Puja', 'greeting' => 'Happy Durga Puja!', 'emoji' => '🪔',
                'message' => 'May the festival bring you strength, joy and victory over every challenge.',
                'hashtags' => '#DurgaPuja #ShubhoAshtami',
                'art' => 'Festive Durga Puja atmosphere without any human or divine figures: an illuminated pandal, dhak drums, dhunuchi incense smoke, shiuli flowers, red and white saree drapes, lamps glowing at night.'],
            'dussehra' => ['name' => 'Dussehra', 'greeting' => 'Happy Dussehra!', 'emoji' => '🏹',
                'message' => 'May the victory of good over evil inspire you to overcome every challenge.',
                'hashtags' => '#HappyDussehra #VijayaDashami',
                'art' => 'Dussehra night celebration: a bow and arrow in the foreground, fireworks bursting in the sky, a distant festive effigy silhouette, marigold garlands and diyas.'],
            'diwali' => ['name' => 'Diwali', 'greeting' => 'Happy Diwali!', 'emoji' => '🪔',
                'message' => 'May the festival of lights brighten your life with joy, prosperity and success.',
                'hashtags' => '#HappyDiwali #FestivalOfLights',
                'art' => 'Rows of glowing clay diyas on a colourful rangoli, hanging lanterns, sweets, gentle fireworks in a deep blue night sky, warm golden light.'],
            'christmas' => ['name' => 'Christmas', 'greeting' => 'Merry Christmas!', 'emoji' => '🎄',
                'message' => 'Wishing you joy, peace and warmth this Christmas.',
                'hashtags' => '#MerryChristmas', 'effect' => 'snow',
                'art' => 'A cosy decorated Christmas tree with warm fairy lights, a glowing star on top, wrapped gifts, a star lantern and snowflakes, warm red, green and gold palette.'],
        ];
    }

    /** Festival due on $date (Y-m-d), or null. */
    public static function festivalOn(string $date): ?array
    {
        $dates = self::festivalDates(substr($date, 0, 4));
        $key = array_search($date, $dates, true);
        $all = self::festivals();
        return $key !== false && isset($all[$key]) ? ['key' => $key, 'date' => $date] + $all[$key] : null;
    }

    /** Upcoming festivals from $fromDate, [['key','date','name'], ...]. */
    public static function upcoming(string $fromDate, int $limit = 6): array
    {
        $year = (int)substr($fromDate, 0, 4);
        $rows = [];
        foreach ([$year, $year + 1] as $y) {
            foreach (self::festivalDates((string)$y) as $key => $date) {
                if ($date >= $fromDate && isset(self::festivals()[$key])) {
                    $rows[] = ['key' => $key, 'date' => $date, 'name' => self::festivals()[$key]['name']];
                }
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($a['date'], $b['date']);
        });
        return array_slice($rows, 0, $limit);
    }

    /** key => Y-m-d for $year, from festivals.txt then the main site's overrides. */
    public static function festivalDates(string $year): array
    {
        static $cache = [];
        if (isset($cache[$year])) {
            return $cache[$year];
        }
        $lines = (array)@file(__DIR__ . '/festivals.txt', FILE_IGNORE_NEW_LINES);
        $lines = array_merge($lines, preg_split('/\R/', self::mainOption(self::OPT_DATE_OVERRIDES)));
        $dates = [];
        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '' || $line[0] === '#' || !preg_match('/^((\d{4})-)?(\d{2}-\d{2})\s*\|\s*([a-z0-9-]+)\s*$/', $line, $m)) {
                continue;
            }
            if ($m[2] !== '' && $m[2] !== $year) {
                continue;
            }
            $date = $year . '-' . $m[3];
            if (checkdate((int)substr($m[3], 0, 2), (int)substr($m[3], 3, 2), (int)$year)) {
                $dates[$m[4]] = $date;
            }
        }
        return $cache[$year] = $dates;
    }

    /** Option value from the main network site (the current site when it is the main site). */
    public static function mainOption(string $name): string
    {
        $mainPrefix = defined('QA_MYSQL_USERS_PREFIX') ? QA_MYSQL_USERS_PREFIX : QA_MYSQL_TABLE_PREFIX;
        if ($mainPrefix === QA_MYSQL_TABLE_PREFIX || !preg_match('/^\w+$/', $mainPrefix)) {
            return (string)qa_opt($name);
        }
        return (string)qa_db_read_one_value(qa_db_query_sub('SELECT content FROM `' . $mainPrefix . 'options` WHERE title=$', $name), true);
    }

    public static function today(): string
    {
        return (new DateTime('now', new DateTimeZone(SmpConstants::postingTimezone())))->format('Y-m-d');
    }

    /**
     * Post today's festival greeting if due. Runs only from cron (CLI), since generating the
     * artwork can take a while.
     */
    public function runIfDue(): void
    {
        if (PHP_SAPI !== 'cli' || !qa_opt(self::OPT_ENABLED)) {
            return;
        }
        $today = self::today();
        $festival = self::festivalOn($today);
        $hour = (int)(new DateTime('now', new DateTimeZone(SmpConstants::postingTimezone())))->format('G');
        $configuredHour = qa_opt(self::OPT_HOUR);
        if (!$festival || $hour < ($configuredHour === '' || $configuredHour === null ? self::DEFAULT_HOUR : (int)$configuredHour)
            || substr((string)qa_opt(self::OPT_LAST_RUN), 0, 10) === $today) {
            return;
        }
        qa_opt(self::OPT_LAST_RUN, $today); // lock immediately to prevent double posting
        $results = $this->post($festival);
        $ok = array_keys(array_filter($results, function ($r) {
            return !empty($r['success']);
        }));
        $failed = array_diff(array_keys($results), $ok);
        qa_opt(self::OPT_LAST_RUN, $today . ' ' . date('H:i:s') . ' ' . $festival['key']
            . ' ok=' . implode(',', $ok) . ($failed ? ' failed=' . implode(',', $failed) : ''));
    }

    /** Render (if needed) and post the greeting for $festival; returns the posting results. */
    public function post(array $festival): array
    {
        require_once $this->directory . 'SmpPoster.php';
        $poster = new SmpPoster($this->directory);
        if (!$poster->getAccountsForPosting(SmpConstants::CONTENT_FESTIVAL)) {
            return [];
        }
        $images = $this->images($festival);
        if (!$images) {
            $poster->reportFailure('Festival greeting: could not create the image for ' . $festival['name']);
            return [];
        }
        $message = $this->message($festival);
        $results = $poster->postToAll(SmpConstants::CONTENT_FESTIVAL, $message, $images['post'], ['title' => $festival['greeting']]);
        $poster->reportPostingSummary('Festival greeting: ' . $festival['name'], $results, 'Image URL: ' . $images['post'] . "\n\n--- Message ---\n" . $message);
        return $results;
    }

    public function message(array $festival): string
    {
        $site = trim((string)(qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME) ?: qa_opt('site_title')));
        return $festival['emoji'] . ' ' . $festival['greeting'] . "\n\n" . $festival['message']
            . ($site !== '' ? "\n\n— Team " . $site : '') . "\n\n" . $festival['hashtags'];
    }

    /** Today's festival with its wide banner artwork URL ('art_url'), if the artwork exists. */
    public static function todaysBanner(): ?array
    {
        $festival = self::festivalOn(self::today());
        if (!$festival || !is_file($file = self::artworkFile($festival, true))) {
            return null;
        }
        return $festival + ['art_url' => self::artworkUrl($file)];
    }

    /**
     * ['post' => url, 'banner_art' => url]: this site's square post image (rendered if missing) and
     * the shared wide artwork used by the home page banner (generated if missing).
     */
    public function images(array $festival): ?array
    {
        $file = self::imageFile($festival, 'post');
        if (!is_file($file)) {
            $art = $this->artwork($festival);
            if ($art === null || !$this->render($festival, $art, 'post', 1080, 1080, $file)) {
                return null;
            }
        }
        $wide = $this->artwork($festival, true);
        return ['post' => self::imageUrl($file), 'banner_art' => $wide !== null ? self::artworkUrl($wide) : null];
    }

    /** Home page banner: the wide artwork with responsive HTML text, plus the festival's effect. */
    public static function bannerHtml(array $festival): string
    {
        $esc = function ($s) {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };
        $html = '<style>'
            . '.smp-festival-banner{position:relative;overflow:hidden;border-radius:12px;width:95%;box-sizing:border-box;margin:0 auto 18px;min-height:clamp(150px,22vw,280px);'
            . 'background:#222 center right/cover no-repeat;display:flex;align-items:center}'
            . '.smp-festival-banner::before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(0,0,0,.6) 0%,rgba(0,0,0,.25) 55%,rgba(0,0,0,0) 80%)}'
            . '.smp-festival-banner .smp-fb-text{position:relative;padding:clamp(16px,3vw,40px);color:#fff;text-shadow:0 2px 10px rgba(0,0,0,.55);max-width:min(620px,70%)}'
            . '.smp-festival-banner .smp-fb-greeting{font-size:clamp(24px,4.4vw,52px);font-weight:700;line-height:1.1;margin:0}'
            . '.smp-festival-banner .smp-fb-msg{font-size:clamp(13px,1.7vw,20px);line-height:1.4;margin:.5em 0 0;opacity:.95}'
            . '.smp-festival-banner .smp-fb-toggle{position:absolute;right:10px;bottom:8px;background:rgba(0,0,0,.35);color:#fff;border:0;border-radius:14px;'
            . 'padding:3px 10px;font-size:12px;cursor:pointer}'
            . '@media (max-width:575px){.smp-festival-banner{width:calc(100% - 1rem)}}'
            . '@media (max-width:600px){.smp-festival-banner .smp-fb-text{max-width:85%}.smp-festival-banner::before{background:linear-gradient(90deg,rgba(0,0,0,.65),rgba(0,0,0,.35))}}'
            . '</style>'
            . '<div class="smp-festival-banner" style="background-image:url(\'' . $esc($festival['art_url']) . '\')" role="img" aria-label="' . $esc($festival['greeting']) . '">'
            . '<div class="smp-fb-text"><p class="smp-fb-greeting">' . $esc($festival['emoji'] . ' ' . $festival['greeting']) . '</p>'
            . '<p class="smp-fb-msg">' . $esc($festival['message']) . '</p></div>';
        if (($festival['effect'] ?? '') === 'snow') {
            $html .= '<button type="button" class="smp-fb-toggle" id="smp-snow-toggle" hidden>❄ Snow: on</button></div>' . self::snowScript();
        } else {
            $html .= '</div>';
        }
        return $html;
    }

    /**
     * Light snowfall over the page: a click-through canvas with few, small flakes, paused when the
     * tab is hidden, off for prefers-reduced-motion, and switchable by the visitor (remembered).
     */
    private static function snowScript(): string
    {
        return <<<'JS'
<script>
(function(){
  if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  var key = 'smpSnowOff', btn = document.getElementById('smp-snow-toggle');
  var off = false; try { off = localStorage.getItem(key) === '1'; } catch (e) {}
  var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d'), flakes = [], running = false, w, h;
  canvas.setAttribute('aria-hidden', 'true');
  canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:40';
  function size() { w = canvas.width = innerWidth; h = canvas.height = innerHeight; }
  function flake(top) {
    return { x: Math.random() * w, y: top ? -10 : Math.random() * h, r: 1 + Math.random() * 2.4,
      s: 0.3 + Math.random() * 0.8, d: Math.random() * Math.PI * 2, o: 0.45 + Math.random() * 0.45 };
  }
  function frame() {
    if (!running) return;
    ctx.clearRect(0, 0, w, h);
    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      f.y += f.s; f.d += 0.01; f.x += Math.sin(f.d) * 0.4;
      if (f.y > h + 5) flakes[i] = flake(true);
      ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
      ctx.fillStyle = 'rgba(176,206,236,' + f.o + ')'; ctx.fill();
    }
    requestAnimationFrame(frame);
  }
  function start() {
    if (running) return;
    size(); flakes = [];
    for (var i = 0, n = innerWidth < 700 ? 22 : 45; i < n; i++) flakes.push(flake(false));
    document.body.appendChild(canvas); running = true; requestAnimationFrame(frame);
  }
  function stop() { running = false; if (canvas.parentNode) canvas.parentNode.removeChild(canvas); }
  function label() { if (btn) btn.textContent = off ? '❄ Snow: off' : '❄ Snow: on'; }
  addEventListener('resize', function () { if (running) size(); });
  document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else if (!off) start(); });
  if (btn) { btn.hidden = false; btn.addEventListener('click', function () {
    off = !off; try { localStorage.setItem(key, off ? '1' : '0'); } catch (e) {}
    off ? stop() : start(); label();
  }); }
  label(); if (!off) start();
})();
</script>
JS;
    }

    /** Delete this site's rendered images (and optionally the shared artwork) for $festival. */
    public static function clearImages(array $festival, bool $artwork = false): void
    {
        @unlink(self::imageFile($festival, 'post'));
        if ($artwork) {
            @unlink(self::artworkFile($festival));
            @unlink(self::artworkFile($festival, true));
        }
    }

    private static function imageFile(array $festival, string $kind): string
    {
        return QA_BASE_DIR . 'qa-uploads/smp-images/festival_' . substr($festival['date'], 0, 4) . '_' . $festival['key']
            . '.png';
    }

    private static function imageUrl(string $file): string
    {
        return rtrim((string)qa_opt('site_url'), '/') . '/qa-uploads/smp-images/' . basename($file) . '?v=' . filemtime($file);
    }

    private static function artworkFile(array $festival, bool $wide = false): string
    {
        // Shared by all network sites: they use this plugin directory via a symlink.
        return dirname(__DIR__, 2) . '/qa-uploads/smp-festival-art/' . substr($festival['date'], 0, 4) . '_' . $festival['key']
            . ($wide ? '_wide' : '') . '.png';
    }

    /** Shared artwork lives on the main site, so it is served from the main site's URL. */
    private static function artworkUrl(string $file): string
    {
        return rtrim(self::mainOption('site_url'), '/') . '/qa-uploads/smp-festival-art/' . basename($file) . '?v=' . filemtime($file);
    }

    /** Path of the shared AI artwork (square, or 21:9 for the banner), generating it once if missing. */
    public function artwork(array $festival, bool $wide = false): ?string
    {
        $file = self::artworkFile($festival, $wide);
        if (is_file($file)) {
            return $file;
        }
        $locked = (int)qa_db_read_one_value(qa_db_query_sub('SELECT GET_LOCK($, #)', 'smp_festival_art_' . basename($file), 300), true);
        try {
            if (is_file($file)) {
                return $file;
            }
            $prompt = $festival['art'] . self::ART_RULES
                . ($wide ? ' Wide panoramic banner composition; keep the left half calmer and darker for text.' : '');
            $png = $this->geminiImage($prompt, $wide ? '21:9' : '1:1') ?? $this->openaiImage($prompt, $wide ? '1536x1024' : '1024x1024');
            if ($png === null) {
                return null;
            }
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            file_put_contents($file, $png);
            @chmod($file, 0644); // fetched over HTTP by the social networks
            return is_file($file) ? $file : null;
        } finally {
            if ($locked) {
                qa_db_query_sub('SELECT RELEASE_LOCK($)', 'smp_festival_art_' . basename($file));
            }
        }
    }

    private function geminiImage(string $prompt, string $aspectRatio): ?string
    {
        $key = self::mainOption('openai_gemini_api_key');
        if ($key === '') {
            return null;
        }
        $response = $this->postJson('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent',
            ['x-goog-api-key: ' . $key], [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => $aspectRatio]],
            ]);
        foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (!empty($part['inlineData']['data'])) {
                return $this->toPng(base64_decode($part['inlineData']['data']));
            }
        }
        return null;
    }

    private function openaiImage(string $prompt, string $size): ?string
    {
        $key = self::mainOption(SmpConstants::OPT_OPENAI_KEY);
        if ($key === '') {
            return null;
        }
        $response = $this->postJson('https://api.openai.com/v1/images/generations', ['Authorization: Bearer ' . $key],
            ['model' => 'gpt-image-1', 'prompt' => $prompt, 'size' => $size, 'n' => 1]);
        $data = $response['data'][0]['b64_json'] ?? '';
        return $data !== '' ? $this->toPng(base64_decode($data)) : null;
    }

    private function postJson(string $url, array $headers, array $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
            CURLOPT_POSTFIELDS => json_encode($body),
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $data = json_decode((string)$raw, true);
        return is_array($data) ? $data : [];
    }

    private function toPng(string $bytes): ?string
    {
        $img = $bytes !== '' ? @imagecreatefromstring($bytes) : false;
        if (!$img) {
            return null;
        }
        ob_start();
        imagepng($img, null, 8);
        imagedestroy($img);
        return (string)ob_get_clean();
    }

    /** Render the branded square greeting image over the artwork with wkhtmltoimage. */
    private function render(array $festival, string $art, string $kind, int $w, int $h, string $file): bool
    {
        $logo = '';
        $logoPath = qa_opt(SmpConstants::OPT_IMAGE_LOGO_URL);
        if ($logoPath && is_file($logoPath)) {
            $logo = '<img class="logo" src="data:' . (mime_content_type($logoPath) ?: 'image/png') . ';base64,'
                . base64_encode(file_get_contents($logoPath)) . '">';
        }
        $esc = function ($s) {
            return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        };
        $site = $esc(qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME) ?: qa_opt('site_title'));
        $host = $esc(parse_url((string)qa_opt('site_url'), PHP_URL_HOST));
        $artUrl = 'file://' . $art;
        $css = 'html,body{margin:0;padding:0;width:' . $w . 'px;height:' . $h . 'px;overflow:hidden;font-family:"DejaVu Sans",sans-serif}'
            . '.bg{position:absolute;left:0;top:0;width:' . $w . 'px;height:' . $h . 'px;background:url(' . $artUrl . ') center center no-repeat;'
            . '-webkit-background-size:cover;background-size:cover}'
            . '.shade{position:absolute;left:0;top:0;width:' . $w . 'px;height:' . $h . 'px;'
            . 'background:-webkit-linear-gradient(top,rgba(0,0,0,0) 45%,rgba(0,0,0,.55) 68%,rgba(0,0,0,.85) 100%)}'
            . '.text{position:absolute;color:#fff;text-shadow:0 3px 12px rgba(0,0,0,.6);'
            . 'left:70px;right:70px;bottom:150px;text-align:center}'
            . '.greeting{font-weight:bold;line-height:1.1;font-size:84px}'
            . '.msg{margin-top:26px;font-size:32px;line-height:1.35;opacity:.95}'
            . '.foot{position:absolute;white-space:nowrap;color:#fff;font-size:26px;text-shadow:0 2px 8px rgba(0,0,0,.7);left:0;right:0;bottom:50px;text-align:center}'
            . '.logo{height:56px;vertical-align:middle;margin-right:14px;background:#fff;border-radius:10px;padding:5px}'
            . '.site{font-weight:bold}.host{opacity:.85}';
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' . $css . '</style></head><body>'
            . '<div class="bg"></div><div class="shade"></div>'
            . '<div class="text"><div class="greeting">' . $esc($festival['greeting']) . '</div>'
            . '<div class="msg">' . $esc($festival['message']) . '</div></div>'
            . '<div class="foot">' . $logo . '<span class="site">' . $site . '</span>' . ($host !== '' ? ' &middot; <span class="host">' . $host . '</span>' : '') . '</div>'
            . '</body></html>';

        $tempHtml = tempnam(sys_get_temp_dir(), 'smp_festival_') . '.html';
        file_put_contents($tempHtml, $html);
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        exec(sprintf('wkhtmltoimage --enable-local-file-access --disable-javascript --width %d --height %d --quality 92 --disable-smart-width --quiet %s %s 2>&1',
            $w, $h, escapeshellarg($tempHtml), escapeshellarg($file)), $output, $exitCode);
        @unlink($tempHtml);
        return $exitCode === 0 && is_file($file);
    }
}
