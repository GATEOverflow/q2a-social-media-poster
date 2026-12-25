<?php

/**
 * Admin page for Social Media Poster plugin.
 * Manages platform accounts, content type settings, and image options.
 */
class SmpAdmin
{
    private string $directory;

    function load_module($directory, $urltoroot)
    {
        $this->directory = $directory;
    }

    function option_default($option)
    {
        require_once $this->directory . 'SmpConstants.php';
        $defaults = [
            SmpConstants::OPT_OPENAI_CONFIG => 'Create a short, engaging social media announcement for the following content. Keep it concise.',
            SmpConstants::OPT_INSTAGRAM_AUTO_IMAGE => '0',
            SmpConstants::OPT_YOUTUBE_AUTO_VIDEO => '0',
            SmpConstants::OPT_MANUAL_SHARE_LEVEL => (string)QA_USER_LEVEL_EDITOR,
            SmpConstants::OPT_IMAGE_WIDTH => '1080',
            SmpConstants::OPT_IMAGE_HEIGHT => '1080',
            SmpConstants::OPT_IMAGE_BG_COLOR => '#FFFFFF',
            SmpConstants::OPT_IMAGE_TEXT_COLOR => '#333333',
            SmpConstants::OPT_IMAGE_FONT_SIZE => '28',
            SmpConstants::OPT_IMAGE_LOGO_URL => '',
            SmpConstants::OPT_IMAGE_STYLE => 'light',
            SmpConstants::OPT_QOTD_ENABLED => '0',
            SmpConstants::OPT_QOTD_HOUR => '9',
            SmpConstants::OPT_QOTD_EXCLUDE_TAGS => '',
            SmpConstants::OPT_QOTD_CATEGORIES => '',
            SmpConstants::OPT_QUOTE_ENABLED => '0',
            SmpConstants::OPT_QUOTE_HOUR => '8',
            SmpConstants::OPT_QUOTE_PROMPT => '',
            SmpConstants::OPT_HISTORY_ENABLED => '0',
            SmpConstants::OPT_CRON_KEY => '',
        ];

        return $defaults[$option] ?? null;
    }

    function init_queries($tableslc)
    {
        $queries = [];
        $tablename = qa_db_add_table_prefix('smp_quotes');
        if (!in_array($tablename, $tableslc)) {
            $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_quotes ('
                . '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, '
                . '`quote_date` DATE NOT NULL, '
                . '`quote_text` TEXT NOT NULL, '
                . '`status` VARCHAR(10) NOT NULL DEFAULT \'pending\', '
                . 'PRIMARY KEY (`id`), '
                . 'KEY `idx_date_status` (`quote_date`, `status`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }
        if (!in_array(qa_db_add_table_prefix('smp_settings'), $tableslc)) {
            $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_settings ('
                . '`title` VARCHAR(64) NOT NULL PRIMARY KEY, '
                . '`content` MEDIUMTEXT NOT NULL'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            // move existing values out of qa_options
            $moved = "(title IN ('smp_image_template','smp_image_css_light','smp_image_css_dark','smp_quote_template','smp_quote_css_light','smp_quote_css_dark',"
                . "'smp_job_template','smp_job_css_light','smp_job_css_dark','smp_expiry_notified') OR title LIKE 'smp\\_recent\\_posts\\_%')";
            $queries[] = 'INSERT IGNORE INTO ^smp_settings (title, content) SELECT title, content FROM ^options WHERE ' . $moved;
            $queries[] = 'DELETE FROM ^options WHERE ' . $moved;
        }
        if (!in_array(qa_db_add_table_prefix('smp_quote_library'), $tableslc)) {
            $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_quote_library ('
                . '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, '
                . '`qhash` CHAR(32) NOT NULL, '
                . '`quote` TEXT NOT NULL, '
                . '`author` VARCHAR(120) NOT NULL, '
                . '`last_posted` DATE DEFAULT NULL, '
                . '`audience` VARCHAR(60) NOT NULL DEFAULT \'\', '
                . 'PRIMARY KEY (`id`), UNIQUE KEY `qhash` (`qhash`), KEY `last_posted` (`last_posted`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }
        if (!in_array(qa_db_add_table_prefix('smp_quote_history'), $tableslc)) {
            $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_quote_history ('
                . '`qhash` CHAR(32) NOT NULL PRIMARY KEY, '
                . '`last_posted` DATE NOT NULL'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }
        if (!in_array(qa_db_add_table_prefix('smp_history'), $tableslc)) {
            $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_history ('
                . '`month_day` CHAR(5) NOT NULL PRIMARY KEY, '
                . '`content` TEXT NOT NULL, '
                . '`source_url` VARCHAR(2048) NOT NULL DEFAULT \'\', '
                . '`approved` TINYINT(1) NOT NULL DEFAULT 0, '
                . '`updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        }
            if (!in_array(qa_db_add_table_prefix('smp_history_delivery'), $tableslc)) {
                $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_history_delivery ('
                . '`post_date` DATE NOT NULL, '
                . '`account_id` VARCHAR(64) NOT NULL, '
                . '`status` VARCHAR(16) NOT NULL, '
                . '`updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, '
                . 'PRIMARY KEY (`post_date`, `account_id`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            }
            if (!in_array(qa_db_add_table_prefix('smp_scheduled_posts'), $tableslc)) {
                $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_scheduled_posts ('
                . '`content_type` VARCHAR(32) NOT NULL, '
                . '`post_date` DATE NOT NULL, '
                . '`content` TEXT NOT NULL, '
                . '`status` VARCHAR(16) NOT NULL, '
                . '`updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, '
                . 'PRIMARY KEY (`content_type`, `post_date`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            }
            if (!in_array(qa_db_add_table_prefix('smp_scheduled_delivery'), $tableslc)) {
                $queries[] = 'CREATE TABLE IF NOT EXISTS ^smp_scheduled_delivery ('
                . '`content_type` VARCHAR(32) NOT NULL, '
                . '`post_date` DATE NOT NULL, '
                . '`account_id` VARCHAR(64) NOT NULL, '
                . '`status` VARCHAR(16) NOT NULL, '
                . '`updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, '
                . 'PRIMARY KEY (`content_type`, `post_date`, `account_id`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            }
        return $queries;
    }

    function admin_form(&$qa_content)
    {
        require_once $this->directory . 'SmpConstants.php';

        $saved = false;
        $message = '';
        $previewHtml = '';

        $saveAll = qa_clicked('smp_save_all');

        // Handle manual Meta token refresh
        if (qa_clicked('smp_refresh_meta_tokens')) {
            require_once $this->directory . 'SmpPoster.php';
            $poster = new SmpPoster($this->directory);
            $refreshResults = $poster->autoRefreshMetaTokens();
            $message = 'Meta token refresh: ' . $this->formatRefreshResults($refreshResults);
        }

        // Handle manual Google token refresh
        if (qa_clicked('smp_refresh_google_tokens')) {
            require_once $this->directory . 'SmpPoster.php';
            $poster = new SmpPoster($this->directory);
            $refreshResults = $poster->autoRefreshGoogleTokens();
            $message = 'Google token refresh: ' . $this->formatRefreshResults($refreshResults);
        }

        // Handle manual LinkedIn token refresh
        if (qa_clicked('smp_refresh_linkedin_tokens')) {
            require_once $this->directory . 'SmpPoster.php';
            $poster = new SmpPoster($this->directory);
            $refreshResults = $poster->autoRefreshLinkedInTokens();
            $message = 'LinkedIn token refresh: ' . $this->formatRefreshResults($refreshResults);
        }

        // Show Google OAuth callback result
        $oauthStatus = qa_get('smp_oauth');
        if ($oauthStatus === 'oauth_success') {
            $message = htmlspecialchars(qa_get('smp_oauth_msg') ?? 'Token updated.', ENT_QUOTES, 'UTF-8');
            $saved = true;
        } elseif ($oauthStatus === 'oauth_error') {
            $message = 'OAuth error: ' . htmlspecialchars(qa_get('smp_oauth_msg') ?? 'Unknown error.', ENT_QUOTES, 'UTF-8');
        }

        // Handle form submissions
        if (qa_clicked('smp_save_general') || $saveAll) {
            $this->saveGeneralSettings();
            $saved = true;
        }
        if (qa_clicked('smp_save_content_types') || $saveAll) {
            $this->saveContentTypeSettings();
            $saved = true;
        }
        if (qa_clicked('smp_save_image_settings') || $saveAll) {
            $this->saveImageSettings();
            $saved = true;
        }
        if (qa_clicked('smp_save_daily_settings') || $saveAll) {
            $this->saveDailySettings();
            $saved = true;
        }
        if (qa_clicked('smp_save_autoreply_settings') || $saveAll) {
            $this->saveAutoReplySettings();
            $saved = true;
        }

        if (qa_clicked('smp_festival_preview')) {
            require_once $this->directory . 'SmpFestival.php';
            $next = SmpFestival::upcoming(SmpFestival::today(), 1);
            if (!$next) {
                $message = 'No upcoming festival is configured.';
            } else {
                $festival = SmpFestival::festivalOn($next[0]['date']);
                SmpFestival::clearImages($festival, (bool)qa_post_text('smp_festival_new_art'));
                $images = (new SmpFestival($this->directory))->images($festival);
                $message = $images ? 'Preview for ' . $festival['name'] . ' (' . $festival['date'] . ') generated. Nothing was posted.'
                    : 'Could not generate the festival image (artwork or rendering failed).';
                if ($images) {
                    $previewHtml = '<h3>Festival preview: ' . qa_html($festival['name']) . '</h3>'
                        . '<p><img src="' . qa_html($images['post']) . '" style="max-width:540px;width:100%;border:1px solid #ccc"></p>'
                        . ($images['banner_art'] ? '<p>Home page banner (text is added on the page):<br><img src="' . qa_html($images['banner_art']) . '" style="max-width:900px;width:100%;border:1px solid #ccc"></p>' : '')
                        . '<p>Message:</p><pre style="white-space:pre-wrap">' . qa_html((new SmpFestival($this->directory))->message($festival)) . '</pre>';
                }
            }
        }

        // Quote bank actions
        if (qa_clicked('smp_generate_quote_bank')) {
            require_once $this->directory . 'SmpPoster.php';
            $poster = new SmpPoster($this->directory);
            $startDate = qa_post_text('smp_quote_bank_start') ?: date('Y-m-d');
            $count = max(10, min(500, (int)(qa_post_text('smp_quote_bank_count') ?: 500)));
            $bank = $poster->buildQuoteBankFromLibrary($startDate, $count);
            if (count($bank) === $count) {
                $poster->saveQuoteBank($bank);
                $message = count($bank) . ' unique library quotes scheduled starting from ' . htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8') . '.';
                $saved = true;
            } else {
                $message = 'Not enough eligible unique library quotes for that date range; the existing bank was left unchanged.';
            }
        }
        if (qa_clicked('smp_replace_quote')) {
            require_once $this->directory . 'SmpPoster.php';
            $poster = new SmpPoster($this->directory);
            $replaceId = (int)qa_post_text('smp_replace_quote_id');
            if ($replaceId > 0) {
                if ($poster->replacePendingQuoteFromLibrary($replaceId)) {
                    $message = 'Quote #' . $replaceId . ' replaced.';
                    $saved = true;
                } else {
                    $message = 'No library quote is eligible yet; the 500-day gap is being preserved.';
                }
            }
        }
        if (qa_clicked('smp_edit_quote')) {
            require_once $this->directory . 'SmpPoster.php';
            $poster = new SmpPoster($this->directory);
            $editId = (int)qa_post_text('smp_edit_quote_id');
            $editText = qa_post_text('smp_edit_quote_text');
            if ($editId > 0 && !empty(trim($editText))) {
                $poster->editQuoteById($editId, trim($editText));
                $message = 'Quote #' . $editId . ' updated.';
                $saved = true;
            }
        }
        if (qa_clicked('smp_save_category_routing') || $saveAll) {
            $this->saveCategoryRouting();
            $saved = true;
        }
        if ($saveAll) {
            foreach (SmpConstants::getPlatforms() as $pid => $pinfo) {
                if (!empty($this->getAccounts($pid))) {
                    $this->saveAccountSettings($pid, $pinfo);
                }
            }
            $saved = true;
        }
        if (!$saveAll) {
            // Check for per-platform account actions
            foreach (SmpConstants::getPlatforms() as $platformId => $platformInfo) {
                if (qa_clicked('smp_add_account_' . $platformId)) {
                    $message = $this->addAccount($platformId, $platformInfo);
                    break;
                }
                if (qa_clicked('smp_save_accounts_' . $platformId)) {
                    $this->saveAccountSettings($platformId, $platformInfo);
                    $saved = true;
                    break;
                }

                // Check for delete buttons on individual accounts
                $accounts = $this->getAccounts($platformId);
                foreach ($accounts as $idx => $account) {
                    if (qa_clicked('smp_delete_account_' . $platformId . '_' . $idx)) {
                        $message = $this->deleteAccount($platformId, $idx);
                        break 2;
                    }
                }

                // Check for test post buttons
                foreach ($accounts as $idx => $account) {
                    if (qa_clicked('smp_test_quote_' . $platformId . '_' . $idx)) {
                        $message = $this->testQuotePost($platformId, $idx, $account);
                        break 2;
                    }
                    if (qa_clicked('smp_test_qotd_' . $platformId . '_' . $idx)) {
                        $message = $this->testQotdPost($platformId, $idx, $account);
                        break 2;
                    }
                    if (qa_clicked('smp_preview_quote_' . $platformId . '_' . $idx)) {
                        $previewHtml = $this->previewQuoteImage();
                        break 2;
                    }
                    if (qa_clicked('smp_preview_qotd_' . $platformId . '_' . $idx)) {
                        $previewHtml = $this->previewQotdImage();
                        break 2;
                    }
                }
            }
        }

        // Build the form
        $fields = [];
        $buttons = [];

        $isSuperAdmin = qa_get_logged_in_level() >= QA_USER_LEVEL_SUPER;

        $fields['manual_post_link'] = [
            'type' => 'static',
            'label' => '<a href="' . qa_path_html('smp-manual-post') . '" style="display:inline-block;padding:8px 14px;border:1px solid #4285f4;border-radius:4px;color:#1a73e8;text-decoration:none;font-weight:600;">Open Manual Social Media Composer</a>',
        ];
        $fields['history_calendar_link'] = [
            'type' => 'static',
            'label' => '<a href="' . qa_path_html('smp-history') . '">Review daily history calendar</a>'
                . ' &middot; <a href="' . qa_path_html('smp-routes') . '">View posting destinations</a>',
        ];

        // ========== SECTION: General / OpenAI Settings ==========
        $fields['section_general'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #4285f4;padding-bottom:5px;color:#4285f4;">General Settings</h2>',
        ];

        $currentKey = qa_opt(SmpConstants::OPT_OPENAI_KEY);
        if ($isSuperAdmin) {
            $fields['openai_key'] = [
                'label' => 'OpenAI API Key:',
                'type' => 'text',
                'value' => $currentKey,
                'tags' => 'NAME="smp_openai_key" SIZE="60" placeholder="sk-..."',
                'note' => 'Shared across plugins via <code>qa-openai-api-key</code> option. Changes here will affect other plugins using this key.',
            ];
        } else {
            $maskedKey = !empty($currentKey) ? substr($currentKey, 0, 5) . str_repeat('•', 20) : '<em>not set</em>';
            $fields['openai_key'] = [
                'type' => 'static',
                'label' => 'OpenAI API Key: ' . $maskedKey,
                'note' => 'Only super admins can view and edit API keys.',
            ];
        }

        $fields['openai_config'] = [
            'label' => 'OpenAI System Prompt:',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_OPENAI_CONFIG),
            'tags' => 'NAME="smp_openai_config" SIZE="80"',
            'note' => 'System instructions for generating social media posts',
        ];

        $userLevels = [
            QA_USER_LEVEL_BASIC => 'Registered Users',
            QA_USER_LEVEL_APPROVED => 'Approved Users',
            QA_USER_LEVEL_EXPERT => 'Experts',
            QA_USER_LEVEL_EDITOR => 'Editors (default)',
            QA_USER_LEVEL_MODERATOR => 'Moderators',
            QA_USER_LEVEL_ADMIN => 'Admins',
            QA_USER_LEVEL_SUPER => 'Super Admins',
        ];
        $currentLevel = (int)qa_opt(SmpConstants::OPT_MANUAL_SHARE_LEVEL);
        $levelOptions = '';
        foreach ($userLevels as $lvl => $label) {
            $sel = ($lvl === $currentLevel) ? ' selected' : '';
            $levelOptions .= '<option value="' . $lvl . '"' . $sel . '>' . $label . '</option>';
        }
        $fields['manual_share_level'] = [
            'type' => 'static',
            'label' => 'Manual share minimum level: <select name="smp_manual_share_level">' . $levelOptions . '</select>',
            'note' => 'Users at or above this level see a "Share to Social Media" section when creating posts. Only accounts not already auto-posting for that content type are shown.',
        ];

        $fields['btn_save_general'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_save_general" style="background:#4285f4;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">Save General Settings</button>',
        ];

        // ========== SECTION: Content Type -> Account Mapping ==========
        $fields['section_content'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #34a853;padding-bottom:5px;color:#34a853;">Content Type → Account Routing</h2>',
        ];

        $fields['content_desc'] = [
            'type' => 'static',
            'label' => 'Select which social media accounts to post to for each content type. Configure accounts in the Platform Accounts section below.',
        ];

        $allAccounts = $this->getAllAccountsWithIds();
        $contentTypes = SmpConstants::getAvailableContentTypes();
        $platforms = SmpConstants::getPlatforms();

        if (empty($allAccounts)) {
            $fields['no_accounts'] = [
                'type' => 'static',
                'label' => '<em style="color:#d93025;">No accounts configured yet. Add accounts in the Platform Accounts section below.</em>',
            ];
        } else {
            // Group accounts by platform for display
            $accountsByPlatform = [];
            foreach ($allAccounts as $accountId => $account) {
                $p = $account['_platform'];
                if (!isset($accountsByPlatform[$p])) {
                    $accountsByPlatform[$p] = [];
                }
                $accountsByPlatform[$p][$accountId] = $account;
            }

            foreach ($contentTypes as $ctId => $ctName) {
                $enabledIds = $this->getEnabledAccountIds($ctId);

                $fields['ct_header_' . $ctId] = [
                    'type' => 'static',
                    'label' => '<strong style="font-size:1.1em;color:#333;">' . htmlspecialchars($ctName, ENT_QUOTES, 'UTF-8') . '</strong>',
                ];

                foreach ($accountsByPlatform as $platformId => $platformAccounts) {
                    $platformName = $platforms[$platformId]['name'] ?? $platformId;
                    
                    foreach ($platformAccounts as $accountId => $account) {
                        $checked = in_array($accountId, $enabledIds);
                        $accountName = $account['name'] ?? 'Unnamed';
                        $enabled = !empty($account['enabled']);
                        $statusIcon = $enabled ? '✓' : '✗';
                        $statusColor = $enabled ? '#34a853' : '#d93025';
                        
                        $fields['ct_' . $ctId . '_' . $accountId] = [
                            'label' => '<span style="color:' . $statusColor . ';">' . $statusIcon . '</span> '
                                . htmlspecialchars($platformName, ENT_QUOTES, 'UTF-8') . ': '
                                . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8'),
                            'type' => 'checkbox',
                            'value' => $checked,
                            'tags' => 'NAME="smp_ct_' . $ctId . '_' . $accountId . '"' . ($enabled ? '' : ' disabled'),
                        ];
                    }
                }

                $fields['ct_spacer_' . $ctId] = [
                    'type' => 'static',
                    'label' => '<hr style="border:none;border-top:1px dashed #ccc;margin:8px 0;">',
                ];
            }
        }

        $fields['btn_save_content_types'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_save_content_types" style="background:#34a853;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">Save Content Type Settings</button>',
        ];

        // ========== SECTION: Category Routing (Collapsible) ==========
        $fields['section_category'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #ff9800;padding-bottom:5px;color:#ff9800;">Category-Specific Routing</h2>',
        ];

        // Get categories from Q2A
        $categories = qa_db_read_all_assoc(
            qa_db_query_sub('SELECT categoryid, title, parentid FROM ^categories ORDER BY position'),
            'categoryid'
        );

        $categoryRouting = $this->getCategoryRouting();

        // Build category tree structure
        $categoryTree = $this->buildCategoryTree($categories);

        // Build all category settings as single HTML block
        $catHtml = '<button type="button" onclick="var el=document.getElementById(\'smp-cat-settings\'); el.style.display = el.style.display === \'none\' ? \'block\' : \'none\'; this.textContent = this.textContent.includes(\'Show\') ? \'Hide category settings\' : \'Show category settings\';" style="background:#ff9800;color:#fff;border:none;padding:8px 16px;border-radius:3px;cursor:pointer;margin-bottom:10px;">Show category settings</button>';
        $catHtml .= '<div style="color:#666;font-size:13px;margin-top:5px;margin-bottom:15px;">Route questions from specific categories to additional or different accounts. (Optional)</div>';
        
        $catHtml .= '<div id="smp-cat-settings" style="display:none;border:1px solid #ffe0b2;padding:15px;border-radius:5px;background:#fff8e1;">';

        if (empty($categories)) {
            $catHtml .= '<em style="color:#888;">No categories found. Category routing is optional.</em>';
        } elseif (empty($allAccounts)) {
            $catHtml .= '<em style="color:#d93025;">Configure accounts first to enable category routing.</em>';
        } else {
            $catHtml .= $this->renderCategoryTree($categoryTree, $categories, $categoryRouting, $accountsByPlatform, $platforms, 0);
        }

        $catHtml .= '</div>';

        $fields['category_settings_block'] = [
            'type' => 'static',
            'label' => $catHtml,
        ];

        $fields['btn_save_category_routing'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_save_category_routing" style="background:#ff9800;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">Save Category Routing</button>',
        ];

        // ========== SECTION: Daily Posters (QOTD & Quote) ==========
        $fields['section_daily'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #9c27b0;padding-bottom:5px;color:#9c27b0;">Daily Posters</h2>',
        ];

        $fields['daily_desc'] = [
            'type' => 'static',
            'label' => 'Configure automatic daily postings. Select target accounts in the Content Type Settings above for "Question of the Day" and "Quote of the Day".',
        ];

        // Cron key
        $cronKey = qa_opt(SmpConstants::OPT_CRON_KEY);
        $cronUrl = $cronKey
            ? rtrim(qa_opt('site_url'), '/') . '/qa-plugin/social-media-poster/cron.php?key=' . urlencode($cronKey)
            : '';
        $cronCliPath = $cronKey
            ? 'php ' . __DIR__ . '/cron.php --key=' . $cronKey
            : '';
        $fields['cron_key'] = [
            'label' => 'Cron Secret Key:',
            'type' => 'text',
            'value' => $cronKey,
            'tags' => 'NAME="smp_cron_key" SIZE="40"',
            'note' => 'Set any random secret string to enable cron-based exact-time posting.',
        ];

        // Cron setup instructions
        if ($cronKey) {
            $cronHtml = '<div style="background:#f5f0ff;border:1px solid #d1c4e9;border-radius:6px;padding:14px 18px;margin:5px 0 10px;font-size:12px;">'
                . '<strong style="color:#6a1b9a;">Cron Job Setup</strong> &mdash; Add one of these to your crontab (<code>crontab -e</code>):<br><br>'
                . '<strong>Via HTTP (curl):</strong><br>'
                . '<code style="display:block;background:#fff;padding:6px 10px;border-radius:3px;margin:4px 0 10px;word-break:break-all;font-size:11px;">'
                . '0 * * * * curl -s &quot;' . htmlspecialchars($cronUrl, ENT_QUOTES, 'UTF-8') . '&quot; &gt; /dev/null 2&gt;&amp;1'
                . '</code>'
                . '<strong>Via PHP CLI:</strong><br>'
                . '<code style="display:block;background:#fff;padding:6px 10px;border-radius:3px;margin:4px 0 8px;word-break:break-all;font-size:11px;">'
                . '0 * * * * ' . htmlspecialchars($cronCliPath, ENT_QUOTES, 'UTF-8') . ' &gt; /dev/null 2&gt;&amp;1'
                . '</code>'
                . '<span style="color:#666;">Runs every hour. Posts only trigger at the configured hour if not already posted today.</span>'
                . '</div>';
        } else {
            $cronHtml = '<div style="background:#fff8e1;border:1px solid #ffe082;border-radius:6px;padding:10px 14px;margin:5px 0 10px;font-size:12px;color:#6d4c00;">'
                . 'Set a cron secret key above and save to see cron job setup instructions. '
                . 'Without cron, posts trigger on the first page load after the configured hour.'
                . '</div>';
        }
        $fields['cron_info'] = [
            'type' => 'static',
            'label' => $cronHtml,
        ];

        // Server & browser timezone info
        // Detect system timezone (PHP may default to UTC even if system is IST)
        $systemTz = @trim(shell_exec('cat /etc/timezone 2>/dev/null'))
            ?: @trim(shell_exec("timedatectl 2>/dev/null | grep 'Time zone' | awk '{print $3}'"))
            ?: date_default_timezone_get();
        $prevTz = date_default_timezone_get();
        date_default_timezone_set($systemTz);
        $serverTime = date('Y-m-d H:i:s');
        $serverAbbr = date('T');
        $serverUtcOffset = date('P');
        date_default_timezone_set($prevTz); // restore

        $postingTz = new DateTimeZone(SmpConstants::postingTimezone());
        $postingNow = new DateTime('now', $postingTz);
        $tzNote = '<span style="font-size:12px;">'
            . 'Posting hours use: <strong>' . htmlspecialchars($postingNow->format('Y-m-d H:i:s')) . '</strong> '
            . htmlspecialchars($postingTz->getName()) . ' (UTC' . $postingNow->format('P') . ')'
            . ' &nbsp;|&nbsp; Server: <strong>' . htmlspecialchars($serverTime) . '</strong> '
            . htmlspecialchars($systemTz) . ' (' . $serverAbbr . ', UTC' . $serverUtcOffset . ')'
            . ' &nbsp;|&nbsp; <span id="smp-user-tz"></span>'
            . '</span>'
            . '<script>'
            . '(function(){'
            . 'var d=new Date();'
            . 'var tz=Intl.DateTimeFormat().resolvedOptions().timeZone;'
            . 'var t=d.toLocaleString("sv-SE",{year:"numeric",month:"2-digit",day:"2-digit",hour:"2-digit",minute:"2-digit",second:"2-digit"});'
            . 'var o=d.getTimezoneOffset(),s=o<=0?"+":"-",h=Math.floor(Math.abs(o)/60),m=Math.abs(o)%60;'
            . 'var off="UTC"+s+("0"+h).slice(-2)+":"+("0"+m).slice(-2);'
            . 'document.getElementById("smp-user-tz").innerHTML="Your browser: <strong>"+t+"</strong> ("+tz+", "+off+")";'
            . '})();'
            . '</script>';
        $fields['timezone_info'] = [
            'type' => 'static',
            'label' => $tzNote,
        ];

        // -- QOTD --
        $fields['qotd_header'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:12px 0 5px;color:#555;">📝 Question of the Day</h3>',
        ];

        $fields['qotd_enabled'] = [
            'label' => 'Enable Question of the Day:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpConstants::OPT_QOTD_ENABLED),
            'tags' => 'NAME="smp_qotd_enabled"',
            'note' => 'Posts a random MCQ question daily (excludes numerical-answers and multiple-selects)',
        ];

        $hourOptions = '';
        $selectedQotdHour = (int)(qa_opt(SmpConstants::OPT_QOTD_HOUR) ?: 9);
        for ($h = 0; $h < 24; $h++) {
            $sel = ($h === $selectedQotdHour) ? ' selected' : '';
            $hourOptions .= '<option value="' . $h . '"' . $sel . '>' . sprintf('%02d:00', $h) . '</option>';
        }
        $fields['qotd_hour'] = [
            'label' => 'Post at hour (' . htmlspecialchars(SmpConstants::postingTimezone(), ENT_QUOTES, 'UTF-8') . '):',
            'type' => 'static',
            'label' => 'Post at hour (' . htmlspecialchars(SmpConstants::postingTimezone(), ENT_QUOTES, 'UTF-8') . '): <select name="smp_qotd_hour">' . $hourOptions . '</select>',
            'note' => 'With cron: schedule one entry per hour. Without cron: triggers on first page load after this hour.',
        ];

        // Build category autocomplete widget
        $qotdCatIds = array_filter(array_map('trim', explode(',', qa_opt(SmpConstants::OPT_QOTD_CATEGORIES) ?: '')));
        $allCats = qa_db_read_all_assoc(
            qa_db_query_sub('SELECT categoryid, title, parentid FROM ^categories ORDER BY title'),
            'categoryid'
        );
        
        // Build category names with parent path for clarity
        $catNames = [];
        foreach ($allCats as $catId => $cat) {
            $path = $cat['title'];
            if (!empty($cat['parentid']) && isset($allCats[$cat['parentid']])) {
                $parent = $allCats[$cat['parentid']];
                $path = $parent['title'] . ' → ' . $path;
                if (!empty($parent['parentid']) && isset($allCats[$parent['parentid']])) {
                    $path = $allCats[$parent['parentid']]['title'] . ' → ' . $path;
                }
            }
            $catNames[$catId] = $path;
        }
        
        // Generate JavaScript data
        $catDataJs = json_encode($catNames, JSON_HEX_APOS | JSON_HEX_QUOT);
        
        // Build selected tags HTML
        $selectedTagsHtml = '';
        foreach ($qotdCatIds as $catId) {
            if (isset($catNames[$catId])) {
                $selectedTagsHtml .= '<span class="smp-cat-tag" data-id="' . (int)$catId . '">'
                    . htmlspecialchars($catNames[$catId], ENT_QUOTES, 'UTF-8')
                    . ' <span class="smp-cat-remove" onclick="smpRemoveCat(' . (int)$catId . ')">×</span></span>';
            }
        }
        
        $catWidgetHtml = '
<style>
.smp-cat-container { margin-top:5px; }
.smp-cat-tags { display:flex; flex-wrap:wrap; gap:5px; margin-bottom:8px; }
.smp-cat-tag { background:#e3f2fd; border:1px solid #90caf9; border-radius:3px; padding:3px 8px; font-size:13px; display:inline-flex; align-items:center; }
.smp-cat-remove { margin-left:6px; cursor:pointer; color:#1976d2; font-weight:bold; }
.smp-cat-remove:hover { color:#d32f2f; }
.smp-cat-input-wrap { position:relative; }
.smp-cat-input { width:300px; padding:6px 10px; border:1px solid #ccc; border-radius:3px; font-size:13px; }
.smp-cat-dropdown { position:absolute; top:100%; left:0; width:300px; max-height:200px; overflow-y:auto; background:#fff; border:1px solid #ccc; border-top:none; border-radius:0 0 3px 3px; display:none; z-index:100; box-shadow:0 2px 8px rgba(0,0,0,0.15); }
.smp-cat-option { padding:8px 10px; cursor:pointer; font-size:13px; }
.smp-cat-option:hover { background:#e3f2fd; }
.smp-cat-option.selected { background:#bbdefb; }
</style>
<div class="smp-cat-container">
    <div class="smp-cat-tags" id="smp-qotd-cat-tags">' . $selectedTagsHtml . '</div>
    <div class="smp-cat-input-wrap">
        <input type="text" class="smp-cat-input" id="smp-qotd-cat-input" placeholder="Type to search categories..." autocomplete="off">
        <div class="smp-cat-dropdown" id="smp-qotd-cat-dropdown"></div>
    </div>
    <input type="hidden" name="smp_qotd_categories" id="smp-qotd-cat-hidden" value="' . htmlspecialchars(implode(',', $qotdCatIds), ENT_QUOTES, 'UTF-8') . '">
    <div style="font-size:12px;color:#666;margin-top:5px;">Leave empty to include all categories</div>
</div>
<script>
(function(){
    var cats = ' . $catDataJs . ';
    var selected = ' . json_encode(array_map('intval', $qotdCatIds)) . ';
    var input = document.getElementById("smp-qotd-cat-input");
    var dropdown = document.getElementById("smp-qotd-cat-dropdown");
    var tagsDiv = document.getElementById("smp-qotd-cat-tags");
    var hidden = document.getElementById("smp-qotd-cat-hidden");
    
    function updateHidden() {
        hidden.value = selected.join(",");
    }
    
    window.smpRemoveCat = function(id) {
        selected = selected.filter(function(x) { return x !== id; });
        var tag = tagsDiv.querySelector("[data-id=\"" + id + "\"]");
        if (tag) tag.remove();
        updateHidden();
    };
    
    function addCat(id, name) {
        if (selected.indexOf(id) !== -1) return;
        selected.push(id);
        var tag = document.createElement("span");
        tag.className = "smp-cat-tag";
        tag.setAttribute("data-id", id);
        tag.innerHTML = name.replace(/</g,"&lt;") + " <span class=\"smp-cat-remove\" onclick=\"smpRemoveCat(" + id + ")\">×</span>";
        tagsDiv.appendChild(tag);
        updateHidden();
        input.value = "";
        dropdown.style.display = "none";
    }
    
    function showDropdown(filter) {
        dropdown.innerHTML = "";
        var count = 0;
        for (var id in cats) {
            if (selected.indexOf(parseInt(id)) !== -1) continue;
            if (filter && cats[id].toLowerCase().indexOf(filter.toLowerCase()) === -1) continue;
            var opt = document.createElement("div");
            opt.className = "smp-cat-option";
            opt.textContent = cats[id];
            opt.setAttribute("data-id", id);
            opt.onclick = (function(i, n) { return function() { addCat(parseInt(i), n); }; })(id, cats[id]);
            dropdown.appendChild(opt);
            count++;
            if (count >= 10) break;
        }
        dropdown.style.display = count > 0 ? "block" : "none";
    }
    
    input.addEventListener("focus", function() { showDropdown(input.value); });
    input.addEventListener("input", function() { showDropdown(input.value); });
    input.addEventListener("blur", function() { setTimeout(function() { dropdown.style.display = "none"; }, 200); });
})();
</script>';
        
        $fields['qotd_categories'] = [
            'label' => 'Restrict to categories:',
            'type' => 'static',
            'label' => 'Restrict to categories:' . $catWidgetHtml,
        ];

        $fields['qotd_exclude_tags'] = [
            'label' => 'Additional tags to exclude (comma-separated):',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_QOTD_EXCLUDE_TAGS),
            'tags' => 'NAME="smp_qotd_exclude_tags" SIZE="60"',
            'note' => 'numerical-answers and multiple-selects are always excluded',
        ];

        $lastQotdId = qa_opt(SmpConstants::OPT_QOTD_LAST_POSTID);
        $lastQotdRun = qa_opt(SmpConstants::OPT_QOTD_LAST_RUN) ?: 'Never';
        $fields['qotd_status'] = [
            'type' => 'static',
            'label' => '<em style="color:#888;">Last run: ' . htmlspecialchars($lastQotdRun, ENT_QUOTES, 'UTF-8')
                . ($lastQotdId ? ' | Last question ID: <a href="' . qa_q_path($lastQotdId, '', true) . '">' . (int)$lastQotdId . '</a>' : '')
                . '</em>',
        ];

        $fields['qotd_spacer'] = [
            'type' => 'static',
            'label' => '<hr style="border:none;border-top:1px dashed #ccc;margin:10px 0;">',
        ];

        // -- Quote of the Day --
        $fields['quote_header'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:12px 0 5px;color:#555;">💬 Quote of the Day</h3>',
        ];

        $fields['quote_enabled'] = [
            'label' => 'Enable Quote of the Day:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpConstants::OPT_QUOTE_ENABLED),
            'tags' => 'NAME="smp_quote_enabled"',
            'note' => 'Posts an AI-generated motivational quote daily (requires OpenAI API key)',
        ];

        $quoteHourOptions = '';
        $selectedQuoteHour = (int)(qa_opt(SmpConstants::OPT_QUOTE_HOUR) ?: 8);
        for ($h = 0; $h < 24; $h++) {
            $sel = ($h === $selectedQuoteHour) ? ' selected' : '';
            $quoteHourOptions .= '<option value="' . $h . '"' . $sel . '>' . sprintf('%02d:00', $h) . '</option>';
        }
        $fields['quote_hour'] = [
            'type' => 'static',
            'label' => 'Post at hour (' . htmlspecialchars(SmpConstants::postingTimezone(), ENT_QUOTES, 'UTF-8') . '): <select name="smp_quote_hour">' . $quoteHourOptions . '</select>',
            'note' => 'With cron: schedule one entry per hour. Without cron: triggers on first page load after this hour.',
        ];

        $audienceOptions = '';
        foreach (SmpConstants::QUOTE_AUDIENCES as $value => $label) {
            $sel = $value === (string)qa_opt(SmpConstants::OPT_QUOTE_AUDIENCE) ? ' selected' : '';
            $audienceOptions .= '<option value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"' . $sel . '>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
        }
        $fields['quote_audience'] = [
            'type' => 'static',
            'label' => 'Library quotes for: <select name="smp_quote_audience">' . $audienceOptions . '</select>',
            'note' => 'Untagged quotes in quotes-library.txt go to every site; quotes tagged for a branch (e.g. "text | author | cse") only to sites set to that branch.',
        ];

        $fields['quote_prompt'] = [
            'label' => 'Custom quote generation prompt:',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_QUOTE_PROMPT),
            'tags' => 'NAME="smp_quote_prompt" SIZE="80"',
            'note' => 'Leave blank for default prompt (motivational quotes for competitive exam students)',
        ];

        $lastQuoteRun = qa_opt(SmpConstants::OPT_QUOTE_LAST_RUN) ?: 'Never';
        $fields['quote_status'] = [
            'type' => 'static',
            'label' => '<em style="color:#888;">Last run: ' . htmlspecialchars($lastQuoteRun, ENT_QUOTES, 'UTF-8') . '</em>',
        ];

        // -- Festival greetings --
        require_once $this->directory . 'SmpFestival.php';
        $tzLabel = htmlspecialchars(SmpConstants::postingTimezone(), ENT_QUOTES, 'UTF-8');
        $fields['festival_enabled'] = [
            'label' => 'Enable festival greetings:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpFestival::OPT_ENABLED),
            'tags' => 'NAME="smp_festival_enabled"',
            'note' => 'Posts a greeting image to the "Festival Greetings" accounts on festival days and shows it on the home page that day.',
        ];
        $festivalHour = qa_opt(SmpFestival::OPT_HOUR);
        $festivalHour = ($festivalHour === '' || $festivalHour === null) ? SmpFestival::DEFAULT_HOUR : (int)$festivalHour;
        $festivalHourOptions = '';
        for ($h = 0; $h < 24; $h++) {
            $festivalHourOptions .= '<option value="' . $h . '"' . ($h === $festivalHour ? ' selected' : '') . '>' . sprintf('%02d:00', $h) . '</option>';
        }
        $upcoming = '';
        foreach (SmpFestival::upcoming(SmpFestival::today()) as $row) {
            $upcoming .= '<li>' . htmlspecialchars($row['date'] . ' — ' . $row['name'], ENT_QUOTES, 'UTF-8') . '</li>';
        }
        $isMainSite = !defined('QA_MYSQL_USERS_PREFIX') || QA_MYSQL_USERS_PREFIX === QA_MYSQL_TABLE_PREFIX;
        $fields['festival_hour'] = [
            'type' => 'static',
            'label' => 'Post festival greetings at hour (' . $tzLabel . '): <select name="smp_festival_hour">' . $festivalHourOptions . '</select>'
                . '<div style="margin-top:8px">Upcoming festivals:<ul style="margin:4px 0">' . ($upcoming ?: '<li>None configured</li>') . '</ul></div>'
                . '<div style="margin:4px 0 8px;color:#888"><em>Last run: ' . htmlspecialchars((string)(qa_opt(SmpFestival::OPT_LAST_RUN) ?: 'Never'), ENT_QUOTES, 'UTF-8') . '</em></div>'
                . '<button type="submit" name="smp_festival_preview" value="1" style="padding:4px 12px">Preview next festival image</button> '
                . '<label><input type="checkbox" name="smp_festival_new_art" value="1"> generate new artwork</label>',
            'note' => 'Dates come from festivals.txt' . ($isMainSite ? '; correct moon-dependent dates below.' : ' and the main site\'s date corrections.'),
        ];
        if ($isMainSite) {
            $fields['festival_dates'] = [
                'label' => 'Festival date corrections (all sites):',
                'type' => 'textarea',
                'rows' => 3,
                'value' => qa_html((string)qa_opt(SmpFestival::OPT_DATE_OVERRIDES)),
                'tags' => 'NAME="smp_festival_dates"',
                'note' => 'One per line as YYYY-MM-DD | festival key, e.g. "2027-03-11 | eid-al-fitr". Keys: '
                    . htmlspecialchars(implode(', ', array_keys(SmpFestival::festivals())), ENT_QUOTES, 'UTF-8') . '.',
            ];
        }

        $fields['btn_save_daily_settings'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_save_daily_settings" style="background:#9c27b0;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">Save Daily Poster Settings</button>',
        ];

        // -- Quote Bank --
        $fields['quote_bank_header'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:16px 0 5px;color:#555;">Quote Bank</h3>',
        ];

        $quoteBankHtml = $this->buildQuoteBankUI();
        $fields['quote_bank'] = [
            'type' => 'custom',
            'html' => $quoteBankHtml,
        ];

        // ========== SECTION: Auto-Reply Bot ==========
        $fields['section_autoreply'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #00897b;padding-bottom:5px;color:#00897b;">Auto-Reply Bot</h2>',
        ];
        $fields['autoreply_desc'] = [
            'type' => 'static',
            'label' => 'Monitors Telegram and Facebook for new messages/comments. Uses Gemini AI to detect spam, auto-reply to questions, or email you for manual review.',
        ];

        require_once $this->directory . 'SmpAutoReply.php';

        $fields['autoreply_enabled'] = [
            'label' => 'Enable Auto-Reply Bot:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpAutoReply::OPT_ENABLED),
            'tags' => 'NAME="smp_autoreply_enabled"',
        ];

        $intervalVal = (int)(qa_opt(SmpAutoReply::OPT_INTERVAL) ?: 12);
        $fields['autoreply_interval'] = [
            'label' => 'Check interval (hours):',
            'type' => 'number',
            'value' => $intervalVal,
            'tags' => 'NAME="smp_autoreply_interval" MIN="1" MAX="168" STYLE="width:80px;"',
            'note' => 'How often to check for new replies (default: 12 hours)',
        ];

        $fields['autoreply_model'] = [
            'label' => 'Gemini model:',
            'value' => qa_opt(SmpAutoReply::OPT_GEMINI_MODEL) ?: 'gemini-2.5-flash',
            'tags' => 'NAME="smp_autoreply_gemini_model" SIZE="30"',
            'note' => 'Uses the shared Gemini API key (openai_gemini_api_key option)',
        ];

        $fields['autoreply_spam_action'] = [
            'label' => 'Spam action:',
            'type' => 'select',
            'options' => ['delete' => 'Delete (Telegram) / Hide (Facebook)', 'log' => 'Log only (no deletion)'],
            'value' => qa_opt(SmpAutoReply::OPT_SPAM_ACTION) ?: 'delete',
            'tags' => 'NAME="smp_autoreply_spam_action"',
        ];

        $fields['autoreply_log'] = [
            'label' => 'Email run summary:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpAutoReply::OPT_LOG_ENABLED),
            'tags' => 'NAME="smp_autoreply_log"',
            'note' => 'Send an email summary after each bot run (only if actions were taken)',
        ];

        $fields['autoreply_prompt'] = [
            'label' => 'Custom instructions for the bot:',
            'type' => 'text',
            'value' => qa_opt(SmpAutoReply::OPT_SYSTEM_PROMPT) ?: '',
            'tags' => 'NAME="smp_autoreply_prompt" ROWS="4" COLS="80" STYLE="width:100%;max-width:600px;min-height:80px;"',
            'note' => 'Optional extra instructions appended to the Gemini system prompt',
        ];

        $lastRun = qa_opt(SmpAutoReply::OPT_LAST_RUN);
        $fields['autoreply_status'] = [
            'type' => 'static',
            'label' => '<div style="background:#e0f2f1;border:1px solid #80cbc4;border-radius:6px;padding:10px 14px;margin:5px 0;font-size:12px;">'
                . '<strong>Last run:</strong> ' . ($lastRun ? htmlspecialchars($lastRun, ENT_QUOTES, 'UTF-8') : '<em>Never</em>')
                . '</div>',
        ];

        $fields['autoreply_save'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_save_autoreply_settings" style="background:#00897b;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">Save Auto-Reply Settings</button>',
        ];

        // ========== SECTION: Instagram & YouTube Media Settings ==========
        $fields['section_image'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #ea4335;padding-bottom:5px;color:#ea4335;">Instagram & YouTube Media Settings</h2>',
        ];

        $fields['instagram_auto_image'] = [
            'label' => 'Auto-convert text to image for Instagram:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpConstants::OPT_INSTAGRAM_AUTO_IMAGE),
            'tags' => 'NAME="smp_instagram_auto_image"',
            'note' => 'Generates an image from question text for Instagram posts (requires GD extension)',
        ];

        $fields['youtube_auto_video'] = [
            'label' => 'Auto-generate YouTube Shorts video from text:',
            'type' => 'checkbox',
            'value' => (int)qa_opt(SmpConstants::OPT_YOUTUBE_AUTO_VIDEO),
            'tags' => 'NAME="smp_youtube_auto_video"',
            'note' => 'Creates a short video from the text image and uploads as YouTube Shorts (requires ffmpeg)',
        ];

        $fields['image_width'] = [
            'label' => 'Image Width (px):',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_WIDTH) ?: '1080',
            'tags' => 'NAME="smp_image_width" SIZE="10"',
        ];

        $fields['image_height'] = [
            'label' => 'Image Height (px):',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_HEIGHT) ?: '1080',
            'tags' => 'NAME="smp_image_height" SIZE="10"',
        ];

        $fields['image_bg_color'] = [
            'label' => 'Background Color:',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_BG_COLOR) ?: '#FFFFFF',
            'tags' => 'NAME="smp_image_bg_color" SIZE="10"',
            'note' => 'Hex color (e.g. #FFFFFF)',
        ];

        $fields['image_text_color'] = [
            'label' => 'Text Color:',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_TEXT_COLOR) ?: '#333333',
            'tags' => 'NAME="smp_image_text_color" SIZE="10"',
            'note' => 'Hex color (e.g. #333333)',
        ];

        $fields['image_font_size'] = [
            'label' => 'Font Size:',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_FONT_SIZE) ?: '28',
            'tags' => 'NAME="smp_image_font_size" SIZE="10"',
        ];

        $fields['image_logo_url'] = [
            'label' => 'Logo File Path (server):',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_LOGO_URL),
            'tags' => 'NAME="smp_image_logo_url" SIZE="80"',
            'note' => 'Absolute server path to logo image (e.g. /var/www/html/images/logo.png)',
        ];

        $fields['image_site_name'] = [
            'label' => 'Site Name (on image):',
            'type' => 'text',
            'value' => qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME) ?: '',
            'tags' => 'NAME="smp_image_site_name" SIZE="40"',
            'note' => 'Custom name shown on QOTD images. Leave blank to use the Q2A site title.',
        ];

        $currentStyle = qa_opt(SmpConstants::OPT_IMAGE_STYLE) ?: 'light';
        $showLight = ($currentStyle === 'light') ? 'inline-block' : 'none';
        $showDark = ($currentStyle === 'dark') ? 'inline-block' : 'none';
        $onchange = 'var v=this.value;'
            . '[&#39;smp-pv-light&#39;].forEach(function(id){var e=document.getElementById(id);if(e)e.style.display=v===&#39;light&#39;?&#39;inline-block&#39;:&#39;none&#39;});'
            . '[&#39;smp-pv-dark&#39;].forEach(function(id){var e=document.getElementById(id);if(e)e.style.display=v===&#39;dark&#39;?&#39;inline-block&#39;:&#39;none&#39;});';

        $fields['image_style'] = [
            'label' => 'Image Style:',
            'type' => 'select',
            'options' => ['light' => 'Light (white background, blue accents)', 'dark' => 'Dark (dark background, vibrant accents)'],
            'value' => $currentStyle,
            'tags' => 'NAME="smp_image_style" id="smp_image_style" onchange="' . $onchange . '"',
            'note' => 'Select the visual theme for all generated images (QOTD, Quote, Exam, Job)',
        ];

        // Build logo path and site info for previews
        $logoPath = qa_opt(SmpConstants::OPT_IMAGE_LOGO_URL);

        // Site name for preview
        $pvSiteName = htmlspecialchars(qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME) ?: qa_opt('site_title') ?: qa_opt('site_name') ?: 'Site Name', ENT_QUOTES, 'UTF-8');
        $pvSiteUrl = htmlspecialchars(parse_url(qa_opt('site_url') ?: '', PHP_URL_HOST) ?: '', ENT_QUOTES, 'UTF-8');

        // Build iframe-based previews using actual CSS and templates
        $logoFullTag = '';
        if ($logoPath && file_exists($logoPath)) {
            $logoData = base64_encode(file_get_contents($logoPath));
            $logoMime = mime_content_type($logoPath) ?: 'image/png';
            $logoFullTag = '<img class="logo" src="data:' . $logoMime . ';base64,' . $logoData . '" alt="">';
        }

        $sampleQuestion = '<p>The time complexity of building a heap of n elements is?</p>';
        $sampleOptions = '<div class="option"><div class="option-label">A</div><div class="option-text">O(n)</div></div>'
            . '<div class="option"><div class="option-label">B</div><div class="option-text">O(n log n)</div></div>'
            . '<div class="option"><div class="option-label">C</div><div class="option-text">O(n&sup2;)</div></div>'
            . '<div class="option"><div class="option-label">D</div><div class="option-text">O(log n)</div></div>';

        $qotdTplPv = SmpSettings::opt(SmpConstants::OPT_IMAGE_TEMPLATE);
        if (empty(trim($qotdTplPv ?? ''))) $qotdTplPv = self::getDefaultTemplateHtml();
        $qotdCssLPv = SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_LIGHT);
        if (empty(trim($qotdCssLPv ?? ''))) $qotdCssLPv = self::getDefaultCssLight();
        $qotdCssDPv = SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_DARK);
        if (empty(trim($qotdCssDPv ?? ''))) $qotdCssDPv = self::getDefaultCssDark();

        $qotdPvData = [
            '{{KATEX_CSS}}' => '', '{{SITE_NAME}}' => $pvSiteName,
            '{{LOGO}}' => $logoFullTag, '{{QUESTION}}' => $sampleQuestion,
            '{{OPTIONS}}' => $sampleOptions, '{{SITE_URL}}' => $pvSiteUrl,
        ];
        $lightPreview = $this->buildIframePreview('smp-pv-light', $qotdTplPv, $qotdCssLPv, $qotdPvData, 480, $showLight === 'block', 'Light');
        $darkPreview = $this->buildIframePreview('smp-pv-dark', $qotdTplPv, $qotdCssDPv, $qotdPvData, 480, $showDark === 'block', 'Dark');

        $fields['image_style_preview'] = [
            'type' => 'static',
            'label' => 'Style Preview:',
            'value' => $lightPreview . $darkPreview,
        ];

        // Editable CSS for light theme
        $defaultCssLight = self::getDefaultCssLight();
        $currentCssLight = SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_LIGHT);
        $cssLightValue = !empty(trim($currentCssLight ?? '')) ? $currentCssLight : $defaultCssLight;
        $fields['image_css_light'] = [
            'label' => 'Light Theme CSS:',
            'type' => 'text',
            'rows' => 14,
            'value' => htmlspecialchars($cssLightValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_image_css_light" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="14"',
            'note' => 'CSS for the light style. Use <code>{{WIDTH}}</code> and <code>{{HEIGHT}}</code> for image dimensions. Leave empty to use default.',
        ];

        // Editable CSS for dark theme
        $defaultCssDark = self::getDefaultCssDark();
        $currentCssDark = SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_DARK);
        $cssDarkValue = !empty(trim($currentCssDark ?? '')) ? $currentCssDark : $defaultCssDark;
        $fields['image_css_dark'] = [
            'label' => 'Dark Theme CSS:',
            'type' => 'text',
            'rows' => 14,
            'value' => htmlspecialchars($cssDarkValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_image_css_dark" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="14"',
            'note' => 'CSS for the dark style. Use <code>{{WIDTH}}</code> and <code>{{HEIGHT}}</code> for image dimensions. Leave empty to use default.',
        ];

        $defaultTemplate = self::getDefaultTemplateHtml();
        $currentTemplate = SmpSettings::opt(SmpConstants::OPT_IMAGE_TEMPLATE);
        $templateValue = !empty(trim($currentTemplate ?? '')) ? $currentTemplate : $defaultTemplate;
        $fields['image_template'] = [
            'label' => 'QOTD HTML Template:',
            'type' => 'text',
            'rows' => 18,
            'value' => htmlspecialchars($templateValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_image_template" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="18"',
            'note' => 'Placeholders: <code>{{KATEX_CSS}}</code> <code>{{CSS}}</code> <code>{{SITE_NAME}}</code> <code>{{LOGO}}</code> <code>{{QUESTION}}</code> <code>{{OPTIONS}}</code> <code>{{SITE_URL}}</code>. Leave empty to use default template.',
        ];

        // ============ QUOTE OF THE DAY ============
        $fields['section_quote_template'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:20px 0 8px;color:#9b59b6;border-bottom:1px solid #9b59b6;padding-bottom:4px;">Quote of the Day Template</h3>',
        ];

        $showQuoteLight = ($currentStyle === 'light') ? 'block' : 'none';
        $showQuoteDark = ($currentStyle === 'dark') ? 'block' : 'none';

        $quoteTplPv = SmpSettings::opt(SmpConstants::OPT_QUOTE_TEMPLATE);
        if (empty(trim($quoteTplPv ?? ''))) $quoteTplPv = self::getDefaultQuoteTemplateHtml();
        $quoteCssLPv = SmpSettings::opt(SmpConstants::OPT_QUOTE_CSS_LIGHT);
        if (empty(trim($quoteCssLPv ?? ''))) $quoteCssLPv = self::getDefaultQuoteCss();
        $quoteCssDPv = SmpSettings::opt(SmpConstants::OPT_QUOTE_CSS_DARK);
        if (empty(trim($quoteCssDPv ?? ''))) $quoteCssDPv = self::getDefaultQuoteCssDark();

        $quotePvData = [
            '{{SITE_NAME}}' => $pvSiteName, '{{LOGO}}' => $logoFullTag,
            '{{SITE_URL}}' => $pvSiteUrl,
            '{{QUOTE}}' => 'Success is not final, failure is not fatal: it is the courage to continue that counts.',
            '{{ATTRIBUTION}}' => '&mdash; Winston Churchill',
            '{{HASHTAGS}}' => '#motivation #success',
        ];
        $quotePreviewLight = $this->buildIframePreview('smp-pv-quote-light', $quoteTplPv, $quoteCssLPv, $quotePvData, 480, true, 'Light');
        $quotePreviewDark = $this->buildIframePreview('smp-pv-quote-dark', $quoteTplPv, $quoteCssDPv, $quotePvData, 480, true, 'Dark');

        $fields['quote_preview'] = [
            'type' => 'static',
            'label' => 'Quote Preview (Light &amp; Dark):',
            'value' => '<div style="display:flex;gap:16px;flex-wrap:wrap">' . $quotePreviewLight . $quotePreviewDark . '</div>',
        ];

        $defaultQuoteCssLight = self::getDefaultQuoteCss();
        $currentQuoteCssLight = SmpSettings::opt(SmpConstants::OPT_QUOTE_CSS_LIGHT);
        $quoteCssLightValue = !empty(trim($currentQuoteCssLight ?? '')) ? $currentQuoteCssLight : $defaultQuoteCssLight;
        $fields['quote_css_light'] = [
            'label' => 'Quote Light CSS:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($quoteCssLightValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_quote_css_light" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Light CSS for quote images. Use <code>{{WIDTH}}</code> and <code>{{HEIGHT}}</code>. Leave empty for default.',
        ];

        $defaultQuoteCssDark = self::getDefaultQuoteCssDark();
        $currentQuoteCssDark = SmpSettings::opt(SmpConstants::OPT_QUOTE_CSS_DARK);
        $quoteCssDarkValue = !empty(trim($currentQuoteCssDark ?? '')) ? $currentQuoteCssDark : $defaultQuoteCssDark;
        $fields['quote_css_dark'] = [
            'label' => 'Quote Dark CSS:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($quoteCssDarkValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_quote_css_dark" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Dark CSS for quote images. Leave empty for default.',
        ];

        $defaultQuoteTemplate = self::getDefaultQuoteTemplateHtml();
        $currentQuoteTemplate = SmpSettings::opt(SmpConstants::OPT_QUOTE_TEMPLATE);
        $quoteTemplateValue = !empty(trim($currentQuoteTemplate ?? '')) ? $currentQuoteTemplate : $defaultQuoteTemplate;
        $fields['quote_template'] = [
            'label' => 'Quote HTML Template:',
            'type' => 'text',
            'rows' => 12,
            'value' => htmlspecialchars($quoteTemplateValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_quote_template" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="12"',
            'note' => 'Placeholders: <code>{{CSS}}</code> <code>{{LOGO}}</code> <code>{{SITE_NAME}}</code> <code>{{SITE_URL}}</code> <code>{{QUOTE}}</code> <code>{{ATTRIBUTION}}</code> <code>{{HASHTAGS}}</code>',
        ];

        // ============ EXAM ============
        $fields['section_exam_template'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:20px 0 8px;color:#00897b;border-bottom:1px solid #00897b;padding-bottom:4px;">Exam Template</h3>',
        ];

        require_once $this->directory . 'SmpImageGenerator.php';
        $examTplPv = qa_opt(SmpConstants::OPT_EXAM_TEMPLATE);
        if (empty(trim($examTplPv ?? ''))) $examTplPv = self::getDefaultExamTemplateHtml();
        $examCssLPv = qa_opt(SmpConstants::OPT_EXAM_CSS_LIGHT);
        if (empty(trim($examCssLPv ?? ''))) $examCssLPv = self::getDefaultExamCss();
        $examCssDPv = qa_opt(SmpConstants::OPT_EXAM_CSS_DARK);
        if (empty(trim($examCssDPv ?? ''))) $examCssDPv = self::getDefaultExamCssDark();

        $examPvData = [
            '{{SITE_NAME}}' => $pvSiteName, '{{LOGO}}' => $logoFullTag,
            '{{SITE_URL}}' => $pvSiteUrl, '{{TITLE}}' => 'GATE CSE 2027 Mock Test Series',
            '{{HOOK}}' => 'Think you are GATE ready? Prove it today',
            '{{KICKER}}' => 'NEW TEST IS LIVE',
            '{{STATS}}' => SmpImageGenerator::buildExamStatsHtml(['questions' => 65, 'minutes' => 180, 'marks' => 100]),
        ];
        $examPreviewLight = $this->buildIframePreview('smp-pv-exam-light', $examTplPv, $examCssLPv, $examPvData, 480, true, 'Light');
        $examPreviewDark = $this->buildIframePreview('smp-pv-exam-dark', $examTplPv, $examCssDPv, $examPvData, 480, true, 'Dark');

        $fields['exam_preview'] = [
            'type' => 'static',
            'label' => 'Exam Preview (Light &amp; Dark):',
            'value' => '<div style="display:flex;gap:16px;flex-wrap:wrap">' . $examPreviewLight . $examPreviewDark . '</div>',
        ];

        $defaultExamCssLight = self::getDefaultExamCss();
        $currentExamCssLight = qa_opt(SmpConstants::OPT_EXAM_CSS_LIGHT);
        $examCssLightValue = !empty(trim($currentExamCssLight ?? '')) ? $currentExamCssLight : $defaultExamCssLight;
        $fields['exam_css_light'] = [
            'label' => 'Exam Light CSS:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($examCssLightValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_exam_css_light" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Light CSS for exam images. Use <code>{{WIDTH}}</code> and <code>{{HEIGHT}}</code>. Leave empty for default.',
        ];

        $defaultExamCssDark = self::getDefaultExamCssDark();
        $currentExamCssDark = qa_opt(SmpConstants::OPT_EXAM_CSS_DARK);
        $examCssDarkValue = !empty(trim($currentExamCssDark ?? '')) ? $currentExamCssDark : $defaultExamCssDark;
        $fields['exam_css_dark'] = [
            'label' => 'Exam Dark CSS:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($examCssDarkValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_exam_css_dark" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Dark CSS for exam images. Leave empty for default.',
        ];

        $defaultExamTemplate = self::getDefaultExamTemplateHtml();
        $currentExamTemplate = qa_opt(SmpConstants::OPT_EXAM_TEMPLATE);
        $examTemplateValue = !empty(trim($currentExamTemplate ?? '')) ? $currentExamTemplate : $defaultExamTemplate;
        $fields['exam_template'] = [
            'label' => 'Exam HTML Template:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($examTemplateValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_exam_template" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Placeholders: <code>{{CSS}}</code> <code>{{LOGO}}</code> <code>{{SITE_NAME}}</code> <code>{{SITE_URL}}</code> <code>{{TITLE}}</code> <code>{{HOOK}}</code> (AI headline) <code>{{KICKER}}</code> (rotating label) <code>{{STATS}}</code> (tests/questions/minutes/marks)',
        ];

        // ============ JOB ============
        $fields['section_job_template'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:20px 0 8px;color:#e65100;border-bottom:1px solid #e65100;padding-bottom:4px;">Job Template</h3>',
        ];

        $jobTplPv = SmpSettings::opt(SmpConstants::OPT_JOB_TEMPLATE);
        if (empty(trim($jobTplPv ?? ''))) $jobTplPv = self::getDefaultJobTemplateHtml();
        $jobCssLPv = SmpSettings::opt(SmpConstants::OPT_JOB_CSS_LIGHT);
        if (empty(trim($jobCssLPv ?? ''))) $jobCssLPv = self::getDefaultJobCss();
        $jobCssDPv = SmpSettings::opt(SmpConstants::OPT_JOB_CSS_DARK);
        if (empty(trim($jobCssDPv ?? ''))) $jobCssDPv = self::getDefaultJobCssDark();

        $jobPvData = [
            '{{SITE_NAME}}' => $pvSiteName, '{{LOGO}}' => $logoFullTag,
            '{{SITE_URL}}' => $pvSiteUrl, '{{TITLE}}' => 'Senior Software Engineer &mdash; Remote',
        ];
        $jobPreviewLight = $this->buildIframePreview('smp-pv-job-light', $jobTplPv, $jobCssLPv, $jobPvData, 480, true, 'Light');
        $jobPreviewDark = $this->buildIframePreview('smp-pv-job-dark', $jobTplPv, $jobCssDPv, $jobPvData, 480, true, 'Dark');

        $fields['job_preview'] = [
            'type' => 'static',
            'label' => 'Job Preview (Light &amp; Dark):',
            'value' => '<div style="display:flex;gap:16px;flex-wrap:wrap">' . $jobPreviewLight . $jobPreviewDark . '</div>',
        ];

        $defaultJobCssLight = self::getDefaultJobCss();
        $currentJobCssLight = SmpSettings::opt(SmpConstants::OPT_JOB_CSS_LIGHT);
        $jobCssLightValue = !empty(trim($currentJobCssLight ?? '')) ? $currentJobCssLight : $defaultJobCssLight;
        $fields['job_css_light'] = [
            'label' => 'Job Light CSS:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($jobCssLightValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_job_css_light" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Light CSS for job images. Use <code>{{WIDTH}}</code> and <code>{{HEIGHT}}</code>. Leave empty for default.',
        ];

        $defaultJobCssDark = self::getDefaultJobCssDark();
        $currentJobCssDark = SmpSettings::opt(SmpConstants::OPT_JOB_CSS_DARK);
        $jobCssDarkValue = !empty(trim($currentJobCssDark ?? '')) ? $currentJobCssDark : $defaultJobCssDark;
        $fields['job_css_dark'] = [
            'label' => 'Job Dark CSS:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($jobCssDarkValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_job_css_dark" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Dark CSS for job images. Leave empty for default.',
        ];

        $defaultJobTemplate = self::getDefaultJobTemplateHtml();
        $currentJobTemplate = SmpSettings::opt(SmpConstants::OPT_JOB_TEMPLATE);
        $jobTemplateValue = !empty(trim($currentJobTemplate ?? '')) ? $currentJobTemplate : $defaultJobTemplate;
        $fields['job_template'] = [
            'label' => 'Job HTML Template:',
            'type' => 'text',
            'rows' => 10,
            'value' => htmlspecialchars($jobTemplateValue, ENT_QUOTES, 'UTF-8'),
            'tags' => 'NAME="smp_job_template" STYLE="width:100%;max-width:800px;font-family:monospace;font-size:12px;white-space:pre;overflow-x:auto" ROWS="10"',
            'note' => 'Placeholders: <code>{{CSS}}</code> <code>{{LOGO}}</code> <code>{{SITE_NAME}}</code> <code>{{SITE_URL}}</code> <code>{{TITLE}}</code>',
        ];

        // Live-preview JavaScript: updates iframe previews when CSS/template textareas change
        $pvLogoJs = json_encode($logoFullTag, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        $pvSiteNameJs = json_encode($pvSiteName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        $pvSiteUrlJs = json_encode($pvSiteUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT);
        $pvImgWJs = (int)(qa_opt(SmpConstants::OPT_IMAGE_WIDTH) ?: 1080);
        $pvImgHJs = (int)(qa_opt(SmpConstants::OPT_IMAGE_HEIGHT) ?: 1080);

        $livePreviewJs = '<script>
(function(){
var W=' . $pvImgWJs . ',H=' . $pvImgHJs . ',LOGO=' . $pvLogoJs . ',SITE=' . $pvSiteNameJs . ',URL=' . $pvSiteUrlJs . ',DS=480;
var scale=Math.round(DS/W*10000)/10000,scaleH=Math.round(H*scale);
var sampleQ="<p>The time complexity of building a heap of n elements is?</p>";
var sampleOpts=\'<div class="option"><div class="option-label">A</div><div class="option-text">O(n)</div></div><div class="option"><div class="option-label">B</div><div class="option-text">O(n log n)</div></div><div class="option"><div class="option-label">C</div><div class="option-text">O(n&sup2;)</div></div><div class="option"><div class="option-label">D</div><div class="option-text">O(log n)</div></div>\';
var sampleQuote="Success is not final, failure is not fatal: it is the courage to continue that counts.";
var sampleAttr="&mdash; Winston Churchill";
var sampleHook="Think you are GATE ready? Prove it today";
var sampleStats=' . json_encode(SmpImageGenerator::buildExamStatsHtml(['questions' => 65, 'minutes' => 180, 'marks' => 100])) . ';
var configs=[
{iframe:"smp-pv-light-iframe",css:"smp_image_css_light",tpl:"smp_image_template",reps:{"{{KATEX_CSS}}":"","{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{QUESTION}}":sampleQ,"{{OPTIONS}}":sampleOpts,"{{SITE_URL}}":URL}},
{iframe:"smp-pv-dark-iframe",css:"smp_image_css_dark",tpl:"smp_image_template",reps:{"{{KATEX_CSS}}":"","{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{QUESTION}}":sampleQ,"{{OPTIONS}}":sampleOpts,"{{SITE_URL}}":URL}},
{iframe:"smp-pv-quote-light-iframe",css:"smp_quote_css_light",tpl:"smp_quote_template",reps:{"{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{SITE_URL}}":URL,"{{QUOTE}}":sampleQuote,"{{ATTRIBUTION}}":sampleAttr,"{{HASHTAGS}}":"#motivation #success"}},
{iframe:"smp-pv-quote-dark-iframe",css:"smp_quote_css_dark",tpl:"smp_quote_template",reps:{"{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{SITE_URL}}":URL,"{{QUOTE}}":sampleQuote,"{{ATTRIBUTION}}":sampleAttr,"{{HASHTAGS}}":"#motivation #success"}},
{iframe:"smp-pv-exam-light-iframe",css:"smp_exam_css_light",tpl:"smp_exam_template",reps:{"{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{SITE_URL}}":URL,"{{TITLE}}":"GATE CSE 2027 Mock Test Series","{{HOOK}}":sampleHook,"{{KICKER}}":"NEW TEST IS LIVE","{{STATS}}":sampleStats}},
{iframe:"smp-pv-exam-dark-iframe",css:"smp_exam_css_dark",tpl:"smp_exam_template",reps:{"{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{SITE_URL}}":URL,"{{TITLE}}":"GATE CSE 2027 Mock Test Series","{{HOOK}}":sampleHook,"{{KICKER}}":"NEW TEST IS LIVE","{{STATS}}":sampleStats}},
{iframe:"smp-pv-job-light-iframe",css:"smp_job_css_light",tpl:"smp_job_template",reps:{"{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{SITE_URL}}":URL,"{{TITLE}}":"Senior Software Engineer &mdash; Remote"}},
{iframe:"smp-pv-job-dark-iframe",css:"smp_job_css_dark",tpl:"smp_job_template",reps:{"{{SITE_NAME}}":SITE,"{{LOGO}}":LOGO,"{{SITE_URL}}":URL,"{{TITLE}}":"Senior Software Engineer &mdash; Remote"}}
];
function getTA(name){return document.querySelector("textarea[name="+name+"]")||document.querySelector("input[name="+name+"]");}
function buildHtml(c){
var tpl=getTA(c.tpl),css=getTA(c.css);if(!tpl||!css)return null;
var cssVal=css.value.replace(/\\{\\{WIDTH\\}\\}/g,W).replace(/\\{\\{HEIGHT\\}\\}/g,H);
var html=tpl.value;html=html.replace(/<link[^>]*href="[^"]*"[^>]*>/g,"");
for(var k in c.reps)html=html.split(k).join(c.reps[k]);
html=html.replace("{{CSS}}",cssVal);
html=html.replace("</head>","<style>html{overflow:hidden!important}body{transform:scale("+scale+")!important;transform-origin:top left!important}</style></head>");
return html;
}
var timers={};
function refreshPreview(idx){
var c=configs[idx],ifr=document.getElementById(c.iframe);if(!ifr)return;
var html=buildHtml(c);if(!html)return;
ifr.srcdoc=html;
}
function debounceRefresh(idx){
if(timers[idx])clearTimeout(timers[idx]);
timers[idx]=setTimeout(function(){refreshPreview(idx);},600);
}
configs.forEach(function(c,i){
var css=getTA(c.css),tpl=getTA(c.tpl);
if(css)css.addEventListener("input",function(){debounceRefresh(i);});
if(tpl)tpl.addEventListener("input",function(){
configs.forEach(function(c2,j){if(c2.tpl===c.tpl)debounceRefresh(j);});
});
});
})();
</script>';

        $fields['live_preview_js'] = [
            'type' => 'custom',
            'html' => $livePreviewJs,
        ];

        $fields['btn_save_image_settings'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_save_image_settings" style="background:#ea4335;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">Save Image Settings</button>',
        ];

        // ========== SECTION: Platform Accounts ==========
        $fields['section_accounts'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #fbbc05;padding-bottom:5px;color:#fbbc05;">Platform Accounts</h2>',
        ];

        foreach ($platforms as $platformId => $platformInfo) {
            $accounts = $this->getAccounts($platformId);

            $fields['platform_header_' . $platformId] = [
                'type' => 'static',
                'label' => '<h3 style="margin:15px 0 5px;color:#555;background:#f5f5f5;padding:8px 12px;border-radius:4px;">'
                    . htmlspecialchars($platformInfo['name'], ENT_QUOTES, 'UTF-8')
                    . ' <span style="font-size:12px;color:#888;">(' . count($accounts) . ' account' . (count($accounts) !== 1 ? 's' : '') . ')</span></h3>',
            ];

            if (empty($accounts)) {
                $fields['no_accounts_' . $platformId] = [
                    'type' => 'static',
                    'label' => '<em style="color:#999;margin-left:12px;">No accounts configured. Click "Add Account" below.</em>',
                ];
            } else {
                foreach ($accounts as $idx => $account) {
                    $acctLabel = htmlspecialchars($account['name'] ?? ('Account ' . ($idx + 1)), ENT_QUOTES, 'UTF-8');
                    $isDefault = !empty($account['is_default']);
                    $isEnabled = !empty($account['enabled']);
                    $expiryDate = $account['token_expiry_date'] ?? '';
                    $expiryBadge = '';
                    if (!empty($expiryDate)) {
                        try {
                            $expiry = new DateTime($expiryDate);
                            $today = new DateTime('today');
                            $diff = $today->diff($expiry);
                            $daysLeft = $diff->invert ? -$diff->days : $diff->days;
                            if ($daysLeft < 0) {
                                $expiryBadge = ' <span style="background:#ea4335;color:#fff;padding:1px 6px;border-radius:3px;font-size:11px;">EXPIRED</span>';
                            } elseif ($daysLeft <= 2) {
                                $expiryBadge = ' <span style="background:#ea4335;color:#fff;padding:1px 6px;border-radius:3px;font-size:11px;">EXPIRES IN ' . $daysLeft . 'd</span>';
                            } elseif ($daysLeft <= 7) {
                                $expiryBadge = ' <span style="background:#fbbc05;color:#333;padding:1px 6px;border-radius:3px;font-size:11px;">EXPIRES IN ' . $daysLeft . 'd</span>';
                            }
                        } catch (Exception $e) {
                            // invalid date, ignore
                        }
                    }
                    $statusBadge = $isDefault
                        ? ' <span style="background:#34a853;color:#fff;padding:1px 6px;border-radius:3px;font-size:11px;">DEFAULT</span>'
                        : '';
                    $enabledBadge = $isEnabled
                        ? ' <span style="background:#4285f4;color:#fff;padding:1px 6px;border-radius:3px;font-size:11px;">ENABLED</span>'
                        : ' <span style="background:#ccc;color:#666;padding:1px 6px;border-radius:3px;font-size:11px;">DISABLED</span>';

                    $fields['acct_header_' . $platformId . '_' . $idx] = [
                        'type' => 'static',
                        'label' => '<div style="margin:8px 0 4px 12px;padding:6px 10px;background:#fafafa;border-left:3px solid #4285f4;"><strong>'
                            . $acctLabel . '</strong>' . $statusBadge . $enabledBadge . $expiryBadge . '</div>',
                    ];

                    $fields['acct_name_' . $platformId . '_' . $idx] = [
                        'label' => '&nbsp;&nbsp;&nbsp;Account Name:',
                        'type' => 'text',
                        'value' => $account['name'] ?? '',
                        'tags' => 'NAME="smp_acct_name_' . $platformId . '_' . $idx . '" SIZE="40"',
                    ];

                    $fields['acct_enabled_' . $platformId . '_' . $idx] = [
                        'label' => '&nbsp;&nbsp;&nbsp;Enabled:',
                        'type' => 'checkbox',
                        'value' => $isEnabled,
                        'tags' => 'NAME="smp_acct_enabled_' . $platformId . '_' . $idx . '"',
                    ];

                    $fields['acct_default_' . $platformId . '_' . $idx] = [
                        'label' => '&nbsp;&nbsp;&nbsp;Default Account:',
                        'type' => 'checkbox',
                        'value' => $isDefault,
                        'tags' => 'NAME="smp_acct_default_' . $platformId . '_' . $idx . '"',
                    ];

                    // Credential fields
                    $creds = $account['credentials'] ?? [];
                    foreach ($platformInfo['fields'] as $fi => $fieldKey) {
                        $fieldLabel = $platformInfo['labels'][$fi] ?? $fieldKey;
                        $credVal = $creds[$fieldKey] ?? '';
                        if (SmpConstants::canEditCredential($platformInfo, $fieldKey, (string)$credVal)) {
                            $fields['acct_cred_' . $platformId . '_' . $idx . '_' . $fieldKey] = [
                                'label' => '&nbsp;&nbsp;&nbsp;' . htmlspecialchars($fieldLabel, ENT_QUOTES, 'UTF-8') . ':',
                                'type' => 'text',
                                'value' => $credVal,
                                'tags' => 'NAME="smp_acct_cred_' . $platformId . '_' . $idx . '_' . $fieldKey . '" SIZE="70" style="font-family:monospace;font-size:12px;"',
                            ];
                            if (qa_get_logged_in_level() < QA_USER_LEVEL_SUPER && in_array($fieldKey, $platformInfo['admin_fill_empty_fields'] ?? [], true)) {
                                $fields['acct_cred_' . $platformId . '_' . $idx . '_' . $fieldKey]['note'] = 'Not set yet. Once saved, only super admins can view or change it.';
                            }
                        } else {
                            $masked = !empty($credVal) ? substr($credVal, 0, 4) . str_repeat('•', 20) : '<em>not set</em>';
                            $fields['acct_cred_' . $platformId . '_' . $idx . '_' . $fieldKey] = [
                                'type' => 'static',
                                'label' => '&nbsp;&nbsp;&nbsp;' . htmlspecialchars($fieldLabel, ENT_QUOTES, 'UTF-8') . ': ' . $masked,
                            ];
                        }
                    }

                    // Token expiry date (auto-detected, read-only display)
                    $expiryVal = $account['token_expiry_date'] ?? '';
                    $expirySource = $account['token_expiry_source'] ?? '';
                    if (!empty($expiryVal)) {
                        $expiryDisplay = htmlspecialchars($expiryVal, ENT_QUOTES, 'UTF-8');
                    } elseif ($expirySource === 'none') {
                        $expiryDisplay = '<em style="color:#888;">Never expires</em>';
                    } else {
                        $expiryDisplay = '<em style="color:#888;">Not yet checked</em>';
                    }
                    $fields['acct_expiry_' . $platformId . '_' . $idx] = [
                        'type' => 'static',
                        'label' => '&nbsp;&nbsp;&nbsp;Token Expiry: ' . $expiryDisplay,
                        'note' => 'Auto-detected from platform API. Tokens are auto-refreshed when within 7 days of expiry.',
                    ];

                    // Show last refreshed time if available
                    $lastRefreshed = $account['token_last_refreshed'] ?? '';
                    if (!empty($lastRefreshed)) {
                        $fields['acct_refreshed_' . $platformId . '_' . $idx] = [
                            'type' => 'static',
                            'label' => '&nbsp;&nbsp;&nbsp;<em style="color:#888;font-size:12px;">Last refreshed: '
                                . htmlspecialchars($lastRefreshed, ENT_QUOTES, 'UTF-8') . '</em>',
                        ];
                    }

                    // Delete button inline for this account
                    $fields['acct_delete_btn_' . $platformId . '_' . $idx] = [
                        'type' => 'static',
                        'label' => '<button type="submit" name="smp_delete_account_' . $platformId . '_' . $idx
                            . '" onclick="return confirm(\'Are you sure you want to delete this account?\')"'
                            . ' style="background:#ea4335;color:#fff;border:none;padding:4px 12px;border-radius:3px;cursor:pointer;margin-left:12px;">Delete '
                            . $acctLabel . '</button>'
                            . ' <button type="submit" name="smp_test_quote_' . $platformId . '_' . $idx
                            . '" onclick="return confirm(\'Send a test Quote of the Day post to this account?\')"'
                            . ' style="background:#ff9800;color:#fff;border:none;padding:4px 12px;border-radius:3px;cursor:pointer;margin-left:4px;">📤 Test Quote</button>'
                            . ' <button type="submit" name="smp_test_qotd_' . $platformId . '_' . $idx
                            . '" onclick="return confirm(\'Send a test Question of the Day post to this account?\')"'
                            . ' style="background:#6a1b9a;color:#fff;border:none;padding:4px 12px;border-radius:3px;cursor:pointer;margin-left:4px;">📝 Test QOTD</button>'
                            . ' <button type="submit" name="smp_preview_quote_' . $platformId . '_' . $idx
                            . '" style="background:#00897b;color:#fff;border:none;padding:4px 12px;border-radius:3px;cursor:pointer;margin-left:4px;">👁 Preview Quote</button>'
                            . ' <button type="submit" name="smp_preview_qotd_' . $platformId . '_' . $idx
                            . '" style="background:#00897b;color:#fff;border:none;padding:4px 12px;border-radius:3px;cursor:pointer;margin-left:4px;">👁 Preview QOTD</button>',
                    ];
                }
            }

            // Save + Add buttons inline for this platform
            $platformBtns = '';
            if (!empty($accounts)) {
                $platformBtns .= '<button type="submit" name="smp_save_accounts_' . $platformId
                    . '" style="background:#4285f4;color:#fff;border:none;padding:6px 16px;border-radius:3px;cursor:pointer;margin:2px;">'
                    . 'Save ' . htmlspecialchars($platformInfo['name'], ENT_QUOTES, 'UTF-8') . ' Accounts</button> ';
            }
            $platformBtns .= '<button type="submit" name="smp_add_account_' . $platformId
                . '" style="background:#34a853;color:#fff;border:none;padding:6px 16px;border-radius:3px;cursor:pointer;margin:2px;">'
                . '+ Add ' . htmlspecialchars($platformInfo['name'], ENT_QUOTES, 'UTF-8') . ' Account</button>';

            $fields['btn_platform_' . $platformId] = [
                'type' => 'static',
                'label' => $platformBtns,
            ];
        }

        // ========== SECTION: Token Management (at bottom) ==========
        $fields['section_tokens'] = [
            'type' => 'static',
            'label' => '<h2 style="margin:20px 0 10px;border-bottom:2px solid #e91e63;padding-bottom:5px;color:#e91e63;">Token Management</h2>',
        ];

        $fields['token_desc'] = [
            'type' => 'static',
            'label' => 'Tokens are checked daily and refreshed automatically when within 7 days of expiry. You can also trigger manual refresh below.',
        ];

        $lastRefresh = qa_opt(SmpConstants::OPT_LAST_TOKEN_REFRESH) ?: 'Never';
        $fields['token_status'] = [
            'type' => 'static',
            'label' => '<em style="color:#888;">Last auto-refresh: ' . htmlspecialchars($lastRefresh, ENT_QUOTES, 'UTF-8') . '</em>',
        ];

        // -- Meta Token Refresh --
        $fields['meta_token_header'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:12px 0 5px;color:#555;">🔵 Meta (Facebook / Instagram / WhatsApp)</h3>',
        ];

        if ($isSuperAdmin) {
            $fields['meta_app_id'] = [
                'label' => 'Meta App ID:',
                'type' => 'text',
                'value' => qa_opt('smp_meta_app_id'),
                'tags' => 'NAME="smp_meta_app_id" SIZE="40" placeholder="Your Facebook App ID"',
                'note' => 'From <a href="https://developers.facebook.com/apps/" target="_blank">developers.facebook.com</a>.',
            ];
            $fields['meta_app_secret'] = [
                'label' => 'Meta App Secret:',
                'type' => 'text',
                'value' => qa_opt('smp_meta_app_secret'),
                'tags' => 'NAME="smp_meta_app_secret" SIZE="60" style="font-family:monospace;font-size:12px;" placeholder="Your Facebook App Secret"',
                'note' => 'Used to exchange short-lived tokens for long-lived ones.',
            ];
        } else {
            $maskedAppId = qa_opt('smp_meta_app_id');
            $maskedAppSecret = qa_opt('smp_meta_app_secret');
            $fields['meta_app_id'] = [
                'type' => 'static',
                'label' => 'Meta App ID: ' . (!empty($maskedAppId) ? substr($maskedAppId, 0, 4) . str_repeat('\u2022', 12) : '<em>not set</em>'),
            ];
            $fields['meta_app_secret'] = [
                'type' => 'static',
                'label' => 'Meta App Secret: ' . (!empty($maskedAppSecret) ? substr($maskedAppSecret, 0, 4) . str_repeat('\u2022', 20) : '<em>not set</em>'),
                'note' => 'Only super admins can view and edit secrets.',
            ];
        }

        // Show Meta account token statuses
        $metaPlatformNames = [
            SmpConstants::PLATFORM_FACEBOOK => 'Facebook',
            SmpConstants::PLATFORM_INSTAGRAM => 'Instagram',
            SmpConstants::PLATFORM_WHATSAPP => 'WhatsApp',
        ];
        foreach ($metaPlatformNames as $mpId => $mpName) {
            $mpAccounts = $this->getAccounts($mpId);
            foreach ($mpAccounts as $mi => $ma) {
                if (empty($ma['enabled'])) continue;
                $maName = $ma['name'] ?? $mpName;
                $maExpiry = $ma['token_expiry_date'] ?? '';
                $maRefreshed = $ma['token_last_refreshed'] ?? '';
                $statusHtml = $mpName . ': <strong>' . htmlspecialchars($maName, ENT_QUOTES, 'UTF-8') . '</strong>';
                if (!empty($maExpiry)) {
                    $statusHtml .= ' — Expires: ' . htmlspecialchars($maExpiry, ENT_QUOTES, 'UTF-8');
                } else {
                    $statusHtml .= ' — <em>Expiry unknown</em>';
                }
                if (!empty($maRefreshed)) {
                    $statusHtml .= ' (last refreshed: ' . htmlspecialchars($maRefreshed, ENT_QUOTES, 'UTF-8') . ')';
                }
                $fields['meta_status_' . $mpId . '_' . $mi] = [
                    'type' => 'static',
                    'label' => '&nbsp;&nbsp;&nbsp;' . $statusHtml,
                ];
            }
        }

        $fields['btn_refresh_meta'] = [
            'type' => 'static',
            'label' => '<button type="submit" name="smp_refresh_meta_tokens" style="background:#1877f2;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">🔄 Refresh Meta Tokens</button>'
                . ' <button type="submit" name="smp_save_general" style="background:#4285f4;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;margin-left:8px;">Save Meta Settings</button>',
        ];

        // -- Google/YouTube Token Refresh --
        $fields['google_token_header'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:16px 0 5px;color:#555;">🔴 Google (YouTube)</h3>',
        ];

        $ytAccounts = $this->getAccounts(SmpConstants::PLATFORM_YOUTUBE);
        $needsGoogleOAuth = false;
        foreach ($ytAccounts as $yi => $ya) {
            if (empty($ya['enabled'])) continue;
            $yaName = $ya['name'] ?? ('YouTube Account ' . ($yi + 1));
            $yaExpiry = $ya['token_expiry_date'] ?? '';
            $yaRefreshed = $ya['token_last_refreshed'] ?? '';
            $yaSource = $ya['token_expiry_source'] ?? '';
            $creds = $ya['credentials'] ?? [];
            $hasRefreshToken = !empty($creds['refresh_token']);
            $hasClientId = !empty($creds['client_id']);
            $statusHtml = 'YouTube: <strong>' . htmlspecialchars($yaName, ENT_QUOTES, 'UTF-8') . '</strong>';

            if ($yaSource === 'invalid') {
                $statusHtml .= ' — <span style="color:#ea4335;font-weight:bold;">Invalid / Revoked</span>';
                $needsGoogleOAuth = true;
            } elseif ($hasClientId && !$hasRefreshToken) {
                $statusHtml .= ' — <span style="color:#e65100;font-weight:bold;">Not authenticated — click below to connect</span>';
                $needsGoogleOAuth = true;
            } elseif (!empty($yaExpiry)) {
                try {
                    $yExpObj = new DateTime($yaExpiry);
                    $yToday = new DateTime('today');
                    if ($yExpObj < $yToday) {
                        $statusHtml .= ' — <span style="color:#ea4335;font-weight:bold;">Expired: ' . htmlspecialchars($yaExpiry, ENT_QUOTES, 'UTF-8') . '</span>';
                        $needsGoogleOAuth = true;
                    } else {
                        $statusHtml .= ' — Expires: ' . htmlspecialchars($yaExpiry, ENT_QUOTES, 'UTF-8');
                    }
                } catch (Exception $e) {
                    $statusHtml .= ' — <span style="color:#ea4335;">Invalid date</span>';
                    $needsGoogleOAuth = true;
                }
            } elseif ($yaSource === 'none') {
                $statusHtml .= ' — <span style="color:#34a853;">Refresh token valid (never expires)</span>';
            } else {
                $statusHtml .= ' — <em>Not yet checked</em>';
            }
            if (!empty($yaRefreshed)) {
                $statusHtml .= ' (last checked: ' . htmlspecialchars($yaRefreshed, ENT_QUOTES, 'UTF-8') . ')';
            }
            $fields['google_status_' . $yi] = [
                'type' => 'static',
                'label' => '&nbsp;&nbsp;&nbsp;' . $statusHtml,
            ];
        }

        $googleBtns = '<button type="submit" name="smp_refresh_google_tokens" style="background:#ea4335;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">🔄 Validate Google Tokens</button>';

        // Show OAuth authenticate/renewal link if any YouTube account needs it
        if ($needsGoogleOAuth && $isSuperAdmin) {
            $googleBtns .= $this->buildGoogleOAuthRenewalHtml($ytAccounts);
        }

        $fields['btn_refresh_google'] = [
            'type' => 'static',
            'label' => $googleBtns,
        ];

        // -- LinkedIn Token Refresh --
        $fields['linkedin_token_header'] = [
            'type' => 'static',
            'label' => '<h3 style="margin:16px 0 5px;color:#555;">🔵 LinkedIn</h3>',
        ];

        $liAccounts = $this->getAccounts(SmpConstants::PLATFORM_LINKEDIN);
        $needsLinkedInOAuth = false;
        foreach ($liAccounts as $li => $la) {
            if (empty($la['enabled'])) continue;
            $laName = $la['name'] ?? ('LinkedIn Account ' . ($li + 1));
            $laExpiry = $la['token_expiry_date'] ?? '';
            $laRefreshed = $la['token_last_refreshed'] ?? '';
            $laSource = $la['token_expiry_source'] ?? '';
            $laCreds = $la['credentials'] ?? [];
            $hasRefreshToken = !empty($laCreds['refresh_token']);
            $hasAccessToken = !empty($laCreds['access_token']);
            $hasClientId = !empty($laCreds['client_id']);
            $isAuthenticated = $hasRefreshToken || $hasAccessToken;
            $statusHtml = 'LinkedIn: <strong>' . htmlspecialchars($laName, ENT_QUOTES, 'UTF-8') . '</strong>';

            if ($laSource === 'invalid') {
                $statusHtml .= ' — <span style="color:#ea4335;font-weight:bold;">Invalid / Revoked</span>';
                $needsLinkedInOAuth = true;
            } elseif ($hasClientId && !$isAuthenticated) {
                $statusHtml .= ' — <span style="color:#e65100;font-weight:bold;">Not authenticated — click below to connect</span>';
                $needsLinkedInOAuth = true;
            } elseif (!empty($laExpiry)) {
                try {
                    $lExpObj = new DateTime($laExpiry);
                    $lToday = new DateTime('today');
                    if ($lExpObj < $lToday) {
                        $statusHtml .= ' — <span style="color:#ea4335;font-weight:bold;">Expired: ' . htmlspecialchars($laExpiry, ENT_QUOTES, 'UTF-8') . '</span>';
                        $needsLinkedInOAuth = true;
                    } else {
                        $statusHtml .= ' — Expires: ' . htmlspecialchars($laExpiry, ENT_QUOTES, 'UTF-8');
                    }
                } catch (Exception $e) {
                    $statusHtml .= ' — <span style="color:#ea4335;">Invalid date</span>';
                    $needsLinkedInOAuth = true;
                }
            } else {
                $statusHtml .= ' — <em>Not yet checked</em>';
            }
            if (!empty($laRefreshed)) {
                $statusHtml .= ' (last checked: ' . htmlspecialchars($laRefreshed, ENT_QUOTES, 'UTF-8') . ')';
            }
            $fields['linkedin_status_' . $li] = [
                'type' => 'static',
                'label' => '&nbsp;&nbsp;&nbsp;' . $statusHtml,
            ];
        }

        $linkedinBtns = '<button type="submit" name="smp_refresh_linkedin_tokens" style="background:#0a66c2;color:#fff;border:none;padding:6px 18px;border-radius:3px;cursor:pointer;">🔄 Validate LinkedIn Tokens</button>';

        // Show OAuth authenticate/renewal link if any LinkedIn account needs it
        if ($needsLinkedInOAuth && $isSuperAdmin) {
            $linkedinBtns .= $this->buildLinkedInOAuthRenewalHtml($liAccounts);
        }

        $fields['btn_refresh_linkedin'] = [
            'type' => 'static',
            'label' => $linkedinBtns,
        ];

        // ========== Save All button at bottom ==========
        $fields['section_save_all'] = [
            'type' => 'static',
            'label' => '<hr style="border:none;border-top:2px solid #333;margin:25px 0 15px;">',
        ];

        $buttons['save_all'] = [
            'label' => 'Save All Settings',
            'tags' => 'NAME="smp_save_all" style="background:#333;color:#fff;border:none;padding:8px 24px;border-radius:4px;cursor:pointer;font-size:14px;"',
        ];

        $ok = null;
        if ($saved) {
            $ok = 'Settings saved successfully.';
        } elseif (!empty($message)) {
            $ok = $message;
        }

        // Inject preview HTML directly into page content (bypasses Q2A's auto-fading ok message)
        if (!empty($previewHtml)) {
            $qa_content['custom_preview'] = $previewHtml;
        }

        return [
            'ok' => $ok,
            'fields' => $fields,
            'buttons' => $buttons,
        ];
    }

    // ========== Helper Methods ==========

    /**
     * Format refresh results into a readable string.
     */
    private function formatRefreshResults(array $results): string
    {
        $lines = [];
        foreach ($results as $key => $r) {
            if (is_string($r)) {
                $lines[] = $r;
            } else {
                $status = $r['status'] ?? '';
                $prefix = ($r['platform'] ?? '') . ' / ' . ($r['account'] ?? '') . ': ';
                if ($status === 'no_change') {
                    $line = $prefix . 'WARNING — ' . ($r['reason'] ?? 'Token could not be extended.');
                } else {
                    $line = $prefix . $status;
                    if (!empty($r['new_expiry'])) $line .= ' (new expiry: ' . $r['new_expiry'] . ')';
                    if (!empty($r['error'])) $line .= ' — ' . $r['error'];
                    if (!empty($r['reason'])) $line .= ' — ' . $r['reason'];
                }
                $lines[] = $line;
            }
        }
        return empty($lines) ? 'No accounts to refresh.' : implode(' | ', $lines);
    }

    /**
     * Build HTML for Google OAuth manual renewal flow.
     */
    private function buildGoogleOAuthRenewalHtml(array $ytAccounts): string
    {
        $html = '<div style="margin-top:12px;padding:12px;background:#fff3e0;border:1px solid #ffe0b2;border-radius:5px;">';
        $html .= '<strong style="color:#e65100;">⚠ Google authentication required</strong><br>';
        $html .= '<p style="margin:8px 0;font-size:13px;">One or more YouTube accounts need to be authenticated with Google:</p>';

        $redirectUri = qa_path_absolute('smp-oauth-callback');
        $html .= '<div style="margin:8px 0;padding:8px;background:#e8f5e9;border:1px solid #c8e6c9;border-radius:4px;font-size:12px;">';
        $html .= '<strong>Required Redirect URI for Google Console:</strong> ';
        $html .= '<code style="background:#fff;padding:2px 6px;border:1px solid #ddd;border-radius:3px;user-select:all;">'
            . htmlspecialchars($redirectUri, ENT_QUOTES, 'UTF-8') . '</code>';
        $html .= '<br><span style="color:#666;">Add this exact URI as an <em>Authorized redirect URI</em> in your '
            . '<a href="https://console.cloud.google.com/apis/credentials" target="_blank">Google Cloud Console</a> OAuth 2.0 client settings.</span>';
        $html .= '</div>';

        foreach ($ytAccounts as $yi => $ya) {
            if (empty($ya['enabled'])) continue;
            $creds = $ya['credentials'] ?? [];
            $clientId = $creds['client_id'] ?? '';
            if (empty($clientId)) continue;

            $yaName = $ya['name'] ?? ('YouTube Account ' . ($yi + 1));
            $hasToken = !empty($creds['refresh_token']);
            $btnLabel = $hasToken ? '🔑 Re-authenticate: ' : '🔑 Authenticate: ';

            $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube',
                'access_type' => 'offline',
                'prompt' => 'consent',
                'state' => 'smp_google_oauth_' . $yi,
            ]);

            $html .= '<div style="margin:6px 0;">';
            $html .= '<a href="' . htmlspecialchars($authUrl, ENT_QUOTES, 'UTF-8') . '" '
                . 'style="background:#ea4335;color:#fff;padding:6px 14px;border-radius:3px;text-decoration:none;font-size:13px;">'
                . $btnLabel . htmlspecialchars($yaName, ENT_QUOTES, 'UTF-8') . '</a>';
            $html .= '</div>';
        }

        $html .= '<div style="margin-top:10px;font-size:12px;color:#666;">';
        $html .= 'Click the button above. After authenticating with Google, the token will be saved automatically and you will be redirected back here.';
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Build HTML for LinkedIn OAuth manual renewal flow.
     */
    private function buildLinkedInOAuthRenewalHtml(array $liAccounts): string
    {
        $html = '<div style="margin-top:12px;padding:12px;background:#e3f2fd;border:1px solid #bbdefb;border-radius:5px;">';
        $html .= '<strong style="color:#0a66c2;">⚠ LinkedIn authentication required</strong><br>';
        $html .= '<p style="margin:8px 0;font-size:13px;">One or more LinkedIn accounts need to be authenticated:</p>';

        $redirectUri = qa_path_absolute('smp-oauth-callback');
        $html .= '<div style="margin:8px 0;padding:8px;background:#e8f5e9;border:1px solid #c8e6c9;border-radius:4px;font-size:12px;">';
        $html .= '<strong>Required Redirect URI for LinkedIn Developer Portal:</strong> ';
        $html .= '<code style="background:#fff;padding:2px 6px;border:1px solid #ddd;border-radius:3px;user-select:all;">'
            . htmlspecialchars($redirectUri, ENT_QUOTES, 'UTF-8') . '</code>';
        $html .= '<br><span style="color:#666;">Add this exact URI as an <em>Authorized redirect URL</em> in your '
            . '<a href="https://www.linkedin.com/developers/apps" target="_blank">LinkedIn Developer Portal</a> app\'s Auth settings.</span>';
        $html .= '</div>';

        foreach ($liAccounts as $li => $la) {
            if (empty($la['enabled'])) continue;
            $laCreds = $la['credentials'] ?? [];
            $clientId = $laCreds['client_id'] ?? '';
            if (empty($clientId)) continue;

            $laName = $la['name'] ?? ('LinkedIn Account ' . ($li + 1));
            $hasToken = !empty($laCreds['refresh_token']) || !empty($laCreds['access_token']);
            $btnLabel = $hasToken ? '🔑 Re-authenticate: ' : '🔑 Authenticate: ';

            $authUrl = 'https://www.linkedin.com/oauth/v2/authorization?' . http_build_query([
                'response_type' => 'code',
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'scope' => 'openid profile w_member_social',
                'state' => 'smp_linkedin_oauth_' . $li,
            ]);

            $html .= '<div style="margin:6px 0;">';
            $html .= '<a href="' . htmlspecialchars($authUrl, ENT_QUOTES, 'UTF-8') . '" '
                . 'style="background:#0a66c2;color:#fff;padding:6px 14px;border-radius:3px;text-decoration:none;font-size:13px;">'
                . $btnLabel . htmlspecialchars($laName, ENT_QUOTES, 'UTF-8') . '</a>';
            $html .= '</div>';
        }

        $html .= '<div style="margin-top:10px;font-size:12px;color:#666;">';
        $html .= 'Click the button above. After authenticating with LinkedIn, the tokens will be saved automatically and you will be redirected back here. '
            . 'Your Author URN will also be auto-detected if not already set.';
        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }


    private function getAccounts(string $platform): array
    {
        $json = qa_opt(SmpConstants::accountsOptionKey($platform));
        if (empty($json)) {
            return [];
        }
        $accounts = json_decode($json, true);
        return is_array($accounts) ? $accounts : [];
    }

    private function saveAccounts(string $platform, array $accounts): void
    {
        qa_opt(SmpConstants::accountsOptionKey($platform), json_encode(array_values($accounts)));
    }

    /**
     * Get all accounts across all platforms with their IDs.
     * Ensures all accounts have an 'id' field.
     */
    private function getAllAccountsWithIds(): array
    {
        $result = [];
        $platforms = SmpConstants::getPlatforms();
        
        foreach ($platforms as $platformId => $platformInfo) {
            $accounts = $this->getAccounts($platformId);
            $modified = false;
            
            foreach ($accounts as $idx => &$account) {
                if (empty($account['id'])) {
                    $account['id'] = SmpConstants::generateAccountId($platformId);
                    $modified = true;
                }
                $account['_platform'] = $platformId;
                $account['_platform_name'] = $platformInfo['name'];
                $result[$account['id']] = $account;
            }
            
            if ($modified) {
                $this->saveAccounts($platformId, $accounts);
            }
        }
        
        return $result;
    }

    /**
     * Get enabled account IDs for a content type.
     */
    private function getEnabledAccountIds(string $contentType): array
    {
        $json = qa_opt(SmpConstants::contentAccountsOptionKey($contentType));
        if (empty($json)) {
            return [];
        }
        $ids = json_decode($json, true);
        return is_array($ids) ? $ids : [];
    }

    /**
     * Get category routing configuration.
     */
    private function getCategoryRouting(): array
    {
        $json = qa_opt(SmpConstants::OPT_CATEGORY_ROUTING);
        if (empty($json)) {
            return [];
        }
        $routing = json_decode($json, true);
        return is_array($routing) ? $routing : [];
    }

    /**
     * Build a tree structure from flat categories array.
     */
    private function buildCategoryTree(array $categories): array
    {
        $tree = [];
        
        // First pass: organize by parent
        foreach ($categories as $catId => $cat) {
            $parentId = $cat['parentid'] ?? null;
            if (empty($parentId)) {
                $tree[$catId] = [];
            }
        }
        
        // Second pass: add children (level 1)
        foreach ($categories as $catId => $cat) {
            $parentId = $cat['parentid'] ?? null;
            if (!empty($parentId) && isset($tree[$parentId])) {
                $tree[$parentId][$catId] = [];
            }
        }
        
        // Third pass: add grandchildren (level 2)
        foreach ($categories as $catId => $cat) {
            $parentId = $cat['parentid'] ?? null;
            if (!empty($parentId) && !isset($tree[$parentId])) {
                // Find parent's parent
                foreach ($tree as $rootId => $children) {
                    if (isset($children[$parentId])) {
                        $tree[$rootId][$parentId][$catId] = [];
                        break;
                    }
                }
            }
        }
        
        return $tree;
    }

    /**
     * Render category tree as HTML with nested indentation.
     */
    private function renderCategoryTree(array $tree, array $categories, array $routing, array $accountsByPlatform, array $platforms, int $level): string
    {
        $html = '';
        $indent = $level * 20;
        $icons = ['📁', '📂', '📄'];
        $icon = $icons[min($level, 2)];
        
        foreach ($tree as $catId => $children) {
            if (!isset($categories[$catId])) continue;
            
            $cat = $categories[$catId];
            $catName = $cat['title'];
            $catConfig = $routing[(string)$catId] ?? ['accounts' => [], 'also_default' => true];
            $catAccounts = $catConfig['accounts'] ?? [];
            $alsoDefault = $catConfig['also_default'] ?? true;
            
            $levelColor = $level === 0 ? '#333' : ($level === 1 ? '#555' : '#777');
            $bgColor = $level === 0 ? '#fff3e0' : 'transparent';
            
            $html .= '<div style="margin-left:' . $indent . 'px;padding:10px;margin-bottom:5px;border-radius:4px;background:' . $bgColor . ';">';
            $html .= '<strong style="color:' . $levelColor . ';font-size:' . (14 - $level) . 'px;">' . $icon . ' ' . htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') . '</strong>';
            
            // Also default checkbox
            $checkedDefault = $alsoDefault ? ' checked' : '';
            $html .= '<div style="margin:8px 0 5px 20px;">';
            $html .= '<label style="font-size:13px;"><input type="checkbox" name="smp_cat_also_default_' . $catId . '" value="1"' . $checkedDefault . '> Also post to default Question accounts</label>';
            $html .= '</div>';
            
            // Account checkboxes
            $html .= '<div style="margin-left:20px;font-size:13px;">';
            foreach ($accountsByPlatform as $platformId => $platformAccounts) {
                $platformName = $platforms[$platformId]['name'] ?? $platformId;
                
                foreach ($platformAccounts as $accountId => $account) {
                    $enabled = !empty($account['enabled']);
                    if (!$enabled) continue;
                    
                    $checked = in_array($accountId, $catAccounts) ? ' checked' : '';
                    $accountName = $account['name'] ?? 'Unnamed';
                    
                    $html .= '<label style="display:inline-block;margin-right:15px;margin-bottom:3px;">';
                    $html .= '<input type="checkbox" name="smp_cat_' . $catId . '_' . $accountId . '" value="1"' . $checked . '> ';
                    $html .= htmlspecialchars($platformName, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8');
                    $html .= '</label>';
                }
            }
            $html .= '</div>';
            
            $html .= '</div>';
            
            // Render children recursively
            if (!empty($children)) {
                $html .= $this->renderCategoryTree($children, $categories, $routing, $accountsByPlatform, $platforms, $level + 1);
            }
        }
        
        return $html;
    }

    private function getEnabledPlatforms(string $contentType): array
    {
        $json = qa_opt(SmpConstants::contentPlatformsOptionKey($contentType));
        if (empty($json)) {
            return [];
        }
        $platforms = json_decode($json, true);
        return is_array($platforms) ? $platforms : [];
    }

    private function addAccount(string $platformId, array $platformInfo): string
    {
        $accounts = $this->getAccounts($platformId);

        $newAccount = [
            'id' => SmpConstants::generateAccountId($platformId),
            'name' => $platformInfo['name'] . ' Account ' . (count($accounts) + 1),
            'enabled' => false,
            'is_default' => empty($accounts), // First account is default
            'token_expiry_date' => '',
            'token_expiry_source' => '',
            'credentials' => [],
        ];

        foreach ($platformInfo['fields'] as $fieldKey) {
            $newAccount['credentials'][$fieldKey] = '';
        }

        $accounts[] = $newAccount;
        $this->saveAccounts($platformId, $accounts);

        return 'New ' . $platformInfo['name'] . ' account added. Fill in the credentials and save.';
    }

    private function deleteAccount(string $platformId, int $index): string
    {
        $accounts = $this->getAccounts($platformId);
        $name = $accounts[$index]['name'] ?? 'Account';
        $wasDefault = !empty($accounts[$index]['is_default']);

        unset($accounts[$index]);
        $accounts = array_values($accounts);

        // If we deleted the default and there are remaining accounts, make the first one default
        if ($wasDefault && !empty($accounts)) {
            $accounts[0]['is_default'] = true;
        }

        $this->saveAccounts($platformId, $accounts);

        return htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ' account deleted.';
    }

    /**
     * Send a test Quote of the Day post to a specific account.
     */
    private function testQuotePost(string $platformId, int $index, array $account): string
    {
        require_once $this->directory . 'SmpPoster.php';
        require_once $this->directory . 'SmpImageGenerator.php';

        $poster = new SmpPoster($this->directory);
        $accountName = $account['name'] ?? ('Account ' . ($index + 1));

        // Get a quote: try today's bank quote, then generate one
        $quote = $poster->getTodayQuote();
        if (empty($quote)) {
            $quote = $poster->openaiGenerateMessage(
                'Generate a motivational Quote of the Day for ' . date('l, F j, Y'),
                qa_opt(SmpConstants::OPT_QUOTE_PROMPT) ?: 'Generate a unique, inspiring motivational quote suitable for students preparing for competitive exams. Include the quote and attribute it to a famous person or mark it as anonymous. Format it nicely for social media with emojis. Add #QuoteOfTheDay #Motivation hashtags.'
            );
        }
        if (empty($quote)) {
            return 'Test failed: Could not get a quote (bank empty and OpenAI unavailable).';
        }

        // Generate image for platforms that need it
        $imageUrl = null;
        if (in_array($platformId, [SmpConstants::PLATFORM_INSTAGRAM, SmpConstants::PLATFORM_YOUTUBE])) {
            $imageGen = new SmpImageGenerator();
            $imageUrl = $imageGen->generateQuoteImage($quote);
        }

        // Add platform info to account for postToPlatform
        $account['_platform'] = $platformId;
        $platforms = SmpConstants::getPlatforms();
        $account['_platform_name'] = $platforms[$platformId]['name'] ?? $platformId;

        $result = $poster->postToPlatform($platformId, $account, $quote, $imageUrl, ['title' => 'Quote of the Day']);

        if (!empty($result['success'])) {
            return '✅ Test quote posted to ' . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($account['_platform_name'], ENT_QUOTES, 'UTF-8') . ') successfully.'
                . (!empty($imageUrl) ? ' Image: ' . htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') : '');
        }

        return '❌ Test quote failed for ' . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($result['error'] ?? 'Unknown error', ENT_QUOTES, 'UTF-8');
    }

    /**
     * Send a test Question of the Day post to a specific account.
     */
    private function testQotdPost(string $platformId, int $index, array $account): string
    {
        require_once $this->directory . 'SmpPoster.php';
        require_once $this->directory . 'SmpImageGenerator.php';
        require_once QA_INCLUDE_DIR . 'app/format.php';

        $poster = new SmpPoster($this->directory);
        $accountName = $account['name'] ?? ('Account ' . ($index + 1));

        // Fetch a random MCQ question, retrying if content overflows the image
        $question = null;
        $imageUrl = null;
        $imageGen = new SmpImageGenerator();
        $triedPostIds = [];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = $this->fetchRandomMcqForTest($triedPostIds);
            if (!$candidate) {
                break;
            }

            $imageUrl = $imageGen->generateFromText(
                $candidate['content'],
                'Question of the Day: ' . $candidate['title'],
                (int)$candidate['postid'],
                true
            );

            if ($imageUrl !== null) {
                $question = $candidate;
                break;
            }

            $triedPostIds[] = (int)$candidate['postid'];
        }

        if (!$question) {
            return '❌ Test QOTD failed: No eligible MCQ question found that fits in the image (tried ' . count($triedPostIds) . ' questions).';
        }

        $postId = (int)$question['postid'];
        $title = $question['title'];
        $url = qa_q_path($postId, $title, true);

        // Build tag hashtags from question's tags
        $tags = $question['tags'] ?? '';
        $tagHashtags = $this->tagsToHashtags($tags);

        // Caption: just title + link (image has the full question content)
        $messageText = "📝 Question of the Day\n\n" . $title . "\n\n";
        $messageText .= "🔗 Answer & Discussion: " . $url;
        $messageText .= "\n\n#QuestionOfTheDay #QOTD" . (!empty($tagHashtags) ? ' ' . $tagHashtags : '');

        // Optionally enhance with OpenAI
        $message = $poster->openaiGenerateMessage(
            $messageText,
            'Reformat this question-of-the-day social media post. Keep the question, options, and link. Make it engaging. Do not reveal the answer.'
        );

        $account['_platform'] = $platformId;
        $platforms = SmpConstants::getPlatforms();
        $account['_platform_name'] = $platforms[$platformId]['name'] ?? $platformId;

        $result = $poster->postToPlatform($platformId, $account, $message, $imageUrl, ['title' => $title]);

        if (!empty($result['success'])) {
            return '✅ Test QOTD posted to ' . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($account['_platform_name'], ENT_QUOTES, 'UTF-8') . '): ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        }

        return '❌ Test QOTD failed for ' . htmlspecialchars($accountName, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($result['error'] ?? 'Unknown error', ENT_QUOTES, 'UTF-8');
    }

    /**
     * Fetch a random MCQ question for test posting.
     */
    private function fetchRandomMcqForTest(array $excludePostIds = []): ?array
    {
        // Use Q2A's basic selectspec so any plugin overrides/filtering get applied
        require_once QA_INCLUDE_DIR . 'db/selects.php';
        $selectspec = qa_db_posts_basic_selectspec(null, true, false);
        $baseSource = $selectspec['source'];

        $excludeWhere = '';
        if (!empty($excludePostIds)) {
            $excludeWhere = ' AND ^posts.postid NOT IN (' . implode(',', array_map('intval', $excludePostIds)) . ')';
        }

        $result = qa_db_query_sub(
            "SELECT ^posts.postid, ^posts.title, ^posts.content, ^posts.tags "
            . "FROM " . $baseSource . " "
            . "JOIN ^ec_answers a ON ^posts.postid = a.postid "
            . "WHERE ^posts.type = 'Q' "
            . "AND ^posts.closedbyid IS NULL "
            . "AND a.answer_str != '' "
            . "AND LENGTH(^posts.content) < 1500 "
            . "AND ^posts.tags NOT LIKE '%numerical-answers%' "
            . "AND ^posts.tags NOT LIKE '%multiple-selects%' "
            . $excludeWhere
            . " ORDER BY RAND() LIMIT 1"
        );
        $row = qa_db_read_one_assoc($result, true);
        return $row ?: null;
    }

    /**
     * Convert Q2A comma-separated tags to hashtag string.
     * E.g. "gate-cse-2025,digital-logic" → "#GateCse2025 #DigitalLogic"
     */
    private function tagsToHashtags(string $tags): string
    {
        if (empty(trim($tags))) {
            return '';
        }

        $tagList = array_map('trim', explode(',', $tags));
        $hashtags = [];

        foreach ($tagList as $tag) {
            if (empty($tag)) {
                continue;
            }
            // Convert hyphenated-tag to CamelCase: "digital-logic" → "DigitalLogic"
            $camel = str_replace(' ', '', ucwords(str_replace('-', ' ', $tag)));
            // Remove any non-alphanumeric characters
            $camel = preg_replace('/[^a-zA-Z0-9]/', '', $camel);
            if (!empty($camel)) {
                $hashtags[] = '#' . $camel;
            }
        }

        return implode(' ', $hashtags);
    }

    /**
     * Extract options from HTML <ol><li> content with proper A/B/C/D labels.
     */
    private function extractOptionsFromHtml(string $content): array
    {
        $options = [];

        if (preg_match('/<ol\b[^>]*>(.*?)<\/ol>/is', $content, $olMatch)) {
            $olTag = $olMatch[0];
            $style = 'upper-alpha';
            if (preg_match('/list-style-type:\s*([a-z-]+)/i', $olTag, $sm)) {
                $style = strtolower(trim($sm[1], "; \t"));
            }

            preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $olMatch[1], $liMatches);
            if (!empty($liMatches[1])) {
                $labels = ['upper-alpha'=>'A','upper-latin'=>'A','lower-alpha'=>'a','lower-latin'=>'a'];
                foreach ($liMatches[1] as $i => $liContent) {
                    if (isset($labels[$style]) || $style === 'upper-alpha') {
                        $label = chr((($style === 'lower-alpha' || $style === 'lower-latin') ? 97 : 65) + $i);
                    } elseif ($style === 'decimal') {
                        $label = (string)($i + 1);
                    } else {
                        $label = chr(65 + $i);
                    }
                    $optionText = trim(html_entity_decode(strip_tags($liContent), ENT_QUOTES, 'UTF-8'));
                    $options[] = $label . ') ' . mb_substr($optionText, 0, 100);
                }
            }
        }

        return $options;
    }

    /**
     * Preview Quote of the Day image (generate but don't post).
     */
    private function previewQuoteImage(): string
    {
        require_once $this->directory . 'SmpPoster.php';
        require_once $this->directory . 'SmpImageGenerator.php';

        $poster = new SmpPoster($this->directory);

        $quote = $poster->getTodayQuote();
        if (empty($quote)) {
            $quote = $poster->openaiGenerateMessage(
                'Generate a motivational Quote of the Day for ' . date('l, F j, Y'),
                qa_opt(SmpConstants::OPT_QUOTE_PROMPT) ?: 'Generate a unique, inspiring motivational quote suitable for students preparing for competitive exams. Include the quote and attribute it to a famous person or mark it as anonymous. Format it nicely for social media with emojis. Add #QuoteOfTheDay #Motivation hashtags.'
            );
        }
        if (empty($quote)) {
            return '❌ Preview failed: Could not get a quote.';
        }

        $imageGen = new SmpImageGenerator();
        $imageUrl = $imageGen->generateQuoteImage($quote);

        if (empty($imageUrl)) {
            return '❌ Preview failed: Image generation failed.';
        }

        $safeUrl = htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8');
        return '<div id="smp-preview-panel" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #dadce0;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,0.12);max-width:540px;">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">'
            . '<span style="font-size:14px;font-weight:500;color:#1a73e8;">📷 Quote Image Preview</span>'
            . '<button onclick="document.getElementById(\'smp-preview-panel\').remove()" style="background:none;border:none;color:#5f6368;font-size:20px;cursor:pointer;padding:4px 8px;border-radius:50%;line-height:1;" onmouseover="this.style.background=\'#f1f3f4\'" onmouseout="this.style.background=\'none\'">✕</button>'
            . '</div>'
            . '<a href="' . $safeUrl . '" target="_blank">'
            . '<img src="' . $safeUrl . '" style="max-width:500px;width:100%;border-radius:8px;display:block;" /></a></div>';
    }

    /**
     * Preview Question of the Day image (generate but don't post).
     */
    private function previewQotdImage(): string
    {
        require_once $this->directory . 'SmpImageGenerator.php';

        $imageGen = new SmpImageGenerator();
        $excludeIds = [];
        $maxAttempts = 5;

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $question = $this->fetchRandomMcqForTest($excludeIds);
            if (!$question) {
                break;
            }

            $title = $question['title'];
            $content = $question['content'];
            $postId = (int)$question['postid'];
            $excludeIds[] = $postId;

            $imageUrl = $imageGen->generateFromText($content, 'Question of the Day: ' . $title, $postId, true);

            if (!empty($imageUrl)) {
                $safeUrl = htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8');
                return '<div id="smp-preview-panel" style="margin:20px 0;padding:20px;background:#fff;border:1px solid #dadce0;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,0.12);max-width:540px;">'
                    . '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">'
                    . '<span style="font-size:14px;font-weight:500;color:#1a73e8;">📝 QOTD Preview — Post #' . $postId . '</span>'
                    . '<button onclick="document.getElementById(\'smp-preview-panel\').remove()" style="background:none;border:none;color:#5f6368;font-size:20px;cursor:pointer;padding:4px 8px;border-radius:50%;line-height:1;" onmouseover="this.style.background=\'#f1f3f4\'" onmouseout="this.style.background=\'none\'">✕</button>'
                    . '</div>'
                    . '<a href="' . $safeUrl . '" target="_blank">'
                    . '<img src="' . $safeUrl . '" style="max-width:500px;width:100%;border-radius:8px;display:block;" /></a></div>';
            }
        }

        return '❌ Preview failed: Could not generate image after ' . $maxAttempts . ' attempts (content too large to fit).';
    }

    private function saveGeneralSettings(): void
    {
        $isSuperAdmin = qa_get_logged_in_level() >= QA_USER_LEVEL_SUPER;

        // Only super admins can change API keys and secrets
        if ($isSuperAdmin) {
            $newKey = qa_post_text('smp_openai_key');
            if ($newKey !== null) {
                qa_opt(SmpConstants::OPT_OPENAI_KEY, trim($newKey));
            }

            $metaAppId = qa_post_text('smp_meta_app_id');
            if ($metaAppId !== null) {
                qa_opt('smp_meta_app_id', trim($metaAppId));
            }
            $metaAppSecret = qa_post_text('smp_meta_app_secret');
            if ($metaAppSecret !== null) {
                qa_opt('smp_meta_app_secret', trim($metaAppSecret));
            }
        }

        qa_opt(SmpConstants::OPT_OPENAI_CONFIG, qa_post_text('smp_openai_config'));

        $manualLevel = qa_post_text('smp_manual_share_level');
        if ($manualLevel !== null) {
            qa_opt(SmpConstants::OPT_MANUAL_SHARE_LEVEL, (int)$manualLevel);
        }
    }

    private function saveContentTypeSettings(): void
    {
        $allAccounts = $this->getAllAccountsWithIds();
        $contentTypes = SmpConstants::getAvailableContentTypes();

        foreach ($contentTypes as $ctId => $ctName) {
            $enabledIds = [];
            foreach ($allAccounts as $accountId => $account) {
                if (qa_post_text('smp_ct_' . $ctId . '_' . $accountId)) {
                    $enabledIds[] = $accountId;
                }
            }
            qa_opt(SmpConstants::contentAccountsOptionKey($ctId), json_encode($enabledIds));
        }
    }

    private function saveImageSettings(): void
    {
        qa_opt(SmpConstants::OPT_INSTAGRAM_AUTO_IMAGE, (int)qa_post_text('smp_instagram_auto_image'));
        qa_opt(SmpConstants::OPT_YOUTUBE_AUTO_VIDEO, (int)qa_post_text('smp_youtube_auto_video'));

        $width = (int)qa_post_text('smp_image_width');
        $height = (int)qa_post_text('smp_image_height');
        qa_opt(SmpConstants::OPT_IMAGE_WIDTH, $width > 0 ? $width : 1080);
        qa_opt(SmpConstants::OPT_IMAGE_HEIGHT, $height > 0 ? $height : 1080);

        $bgColor = qa_post_text('smp_image_bg_color');
        if (preg_match('/^#[0-9A-Fa-f]{3,6}$/', $bgColor)) {
            qa_opt(SmpConstants::OPT_IMAGE_BG_COLOR, $bgColor);
        }

        $textColor = qa_post_text('smp_image_text_color');
        if (preg_match('/^#[0-9A-Fa-f]{3,6}$/', $textColor)) {
            qa_opt(SmpConstants::OPT_IMAGE_TEXT_COLOR, $textColor);
        }

        $fontSize = (int)qa_post_text('smp_image_font_size');
        qa_opt(SmpConstants::OPT_IMAGE_FONT_SIZE, $fontSize > 0 ? $fontSize : 28);

        qa_opt(SmpConstants::OPT_IMAGE_LOGO_URL, qa_post_text('smp_image_logo_url'));

        qa_opt(SmpConstants::OPT_IMAGE_SITE_NAME, trim(qa_post_text('smp_image_site_name') ?? ''));

        $style = qa_post_text('smp_image_style');
        if (in_array($style, ['light', 'dark'])) {
            qa_opt(SmpConstants::OPT_IMAGE_STYLE, $style);
        }

        $template = qa_post_text('smp_image_template') ?? '';
        SmpSettings::opt(SmpConstants::OPT_IMAGE_TEMPLATE, trim($template));

        $cssLight = qa_post_text('smp_image_css_light') ?? '';
        SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_LIGHT, trim($cssLight));

        $cssDark = qa_post_text('smp_image_css_dark') ?? '';
        SmpSettings::opt(SmpConstants::OPT_IMAGE_CSS_DARK, trim($cssDark));

        // Quote template
        $quoteCssLight = qa_post_text('smp_quote_css_light') ?? '';
        SmpSettings::opt(SmpConstants::OPT_QUOTE_CSS_LIGHT, trim($quoteCssLight));
        $quoteCssDark = qa_post_text('smp_quote_css_dark') ?? '';
        SmpSettings::opt(SmpConstants::OPT_QUOTE_CSS_DARK, trim($quoteCssDark));
        $quoteTemplate = qa_post_text('smp_quote_template') ?? '';
        SmpSettings::opt(SmpConstants::OPT_QUOTE_TEMPLATE, trim($quoteTemplate));

        // Exam template
        $examCssLight = qa_post_text('smp_exam_css_light') ?? '';
        qa_opt(SmpConstants::OPT_EXAM_CSS_LIGHT, trim($examCssLight));
        $examCssDark = qa_post_text('smp_exam_css_dark') ?? '';
        qa_opt(SmpConstants::OPT_EXAM_CSS_DARK, trim($examCssDark));
        $examTemplate = qa_post_text('smp_exam_template') ?? '';
        qa_opt(SmpConstants::OPT_EXAM_TEMPLATE, trim($examTemplate));

        // Job template
        $jobCssLight = qa_post_text('smp_job_css_light') ?? '';
        SmpSettings::opt(SmpConstants::OPT_JOB_CSS_LIGHT, trim($jobCssLight));
        $jobCssDark = qa_post_text('smp_job_css_dark') ?? '';
        SmpSettings::opt(SmpConstants::OPT_JOB_CSS_DARK, trim($jobCssDark));
        $jobTemplate = qa_post_text('smp_job_template') ?? '';
        SmpSettings::opt(SmpConstants::OPT_JOB_TEMPLATE, trim($jobTemplate));
    }

    private function saveDailySettings(): void
    {
        qa_opt(SmpConstants::OPT_QOTD_ENABLED, (int)qa_post_text('smp_qotd_enabled'));
        $qotdHour = (int)qa_post_text('smp_qotd_hour');
        qa_opt(SmpConstants::OPT_QOTD_HOUR, max(0, min(23, $qotdHour)));
        qa_opt(SmpConstants::OPT_QOTD_CATEGORIES, qa_post_text('smp_qotd_categories'));
        qa_opt(SmpConstants::OPT_QOTD_EXCLUDE_TAGS, qa_post_text('smp_qotd_exclude_tags'));

        qa_opt(SmpConstants::OPT_QUOTE_ENABLED, (int)qa_post_text('smp_quote_enabled'));
        require_once $this->directory . 'SmpFestival.php';
        qa_opt(SmpFestival::OPT_ENABLED, (int)qa_post_text('smp_festival_enabled'));
        qa_opt(SmpFestival::OPT_HOUR, max(0, min(23, (int)qa_post_text('smp_festival_hour'))));
        if (!defined('QA_MYSQL_USERS_PREFIX') || QA_MYSQL_USERS_PREFIX === QA_MYSQL_TABLE_PREFIX) {
            qa_opt(SmpFestival::OPT_DATE_OVERRIDES, trim((string)qa_post_text('smp_festival_dates')));
        }

        $quoteHour = (int)qa_post_text('smp_quote_hour');
        qa_opt(SmpConstants::OPT_QUOTE_HOUR, max(0, min(23, $quoteHour)));
        qa_opt(SmpConstants::OPT_QUOTE_PROMPT, qa_post_text('smp_quote_prompt'));
        $audience = (string)qa_post_text('smp_quote_audience');
        qa_opt(SmpConstants::OPT_QUOTE_AUDIENCE, array_key_exists($audience, SmpConstants::QUOTE_AUDIENCES) ? $audience : '');

        $cronKey = trim(qa_post_text('smp_cron_key') ?? '');
        qa_opt(SmpConstants::OPT_CRON_KEY, $cronKey);
    }

    private function saveAutoReplySettings(): void
    {
        require_once $this->directory . 'SmpAutoReply.php';
        qa_opt(SmpAutoReply::OPT_ENABLED, (int)qa_post_text('smp_autoreply_enabled'));
        $interval = max(1, min(168, (int)qa_post_text('smp_autoreply_interval')));
        qa_opt(SmpAutoReply::OPT_INTERVAL, $interval ?: 12);
        qa_opt(SmpAutoReply::OPT_GEMINI_MODEL, trim(qa_post_text('smp_autoreply_gemini_model') ?: 'gemini-2.5-flash'));
        qa_opt(SmpAutoReply::OPT_SPAM_ACTION, qa_post_text('smp_autoreply_spam_action') ?: 'delete');
        qa_opt(SmpAutoReply::OPT_LOG_ENABLED, (int)qa_post_text('smp_autoreply_log'));
        qa_opt(SmpAutoReply::OPT_SYSTEM_PROMPT, trim(qa_post_text('smp_autoreply_prompt') ?? ''));
    }

    private function saveCategoryRouting(): void
    {
        $allAccounts = $this->getAllAccountsWithIds();
        $categories = qa_db_read_all_assoc(
            qa_db_query_sub('SELECT categoryid FROM ^categories'),
            'categoryid'
        );

        $routing = [];
        foreach ($categories as $catId => $cat) {
            $catAccounts = [];
            foreach ($allAccounts as $accountId => $account) {
                if (qa_post_text('smp_cat_' . $catId . '_' . $accountId)) {
                    $catAccounts[] = $accountId;
                }
            }
            
            $alsoDefault = (bool)qa_post_text('smp_cat_also_default_' . $catId);
            
            // Only save config if there are category-specific accounts or also_default is false
            if (!empty($catAccounts) || !$alsoDefault) {
                $routing[(string)$catId] = [
                    'accounts' => $catAccounts,
                    'also_default' => $alsoDefault,
                ];
            }
        }

        qa_opt(SmpConstants::OPT_CATEGORY_ROUTING, json_encode($routing));
    }

    private function saveAccountSettings(string $platformId, array $platformInfo): void
    {
        $accounts = $this->getAccounts($platformId);
        $newDefaultIdx = null;

        foreach ($accounts as $idx => &$account) {
            $account['name'] = qa_post_text('smp_acct_name_' . $platformId . '_' . $idx) ?: $account['name'];
            $account['enabled'] = (bool)qa_post_text('smp_acct_enabled_' . $platformId . '_' . $idx);

            $wantsDefault = (bool)qa_post_text('smp_acct_default_' . $platformId . '_' . $idx);
            if ($wantsDefault) {
                $newDefaultIdx = $idx;
            }

            // Super admins can change all credentials; admins only non-secret ones (e.g. Telegram chat/topic)
            foreach ($platformInfo['fields'] as $fieldKey) {
                if (!SmpConstants::canEditCredential($platformInfo, $fieldKey, (string)($account['credentials'][$fieldKey] ?? ''))) {
                    continue;
                }
                $val = qa_post_text('smp_acct_cred_' . $platformId . '_' . $idx . '_' . $fieldKey);
                if ($val !== null) {
                    $account['credentials'][$fieldKey] = $val;
                }
            }

            // token_expiry_date is auto-detected; preserve existing value
        }
        unset($account);

        // Ensure only one default
        foreach ($accounts as $idx => &$acct) {
            $acct['is_default'] = ($idx === $newDefaultIdx);
        }
        unset($acct);

        // If no default was selected, make first enabled one default
        $hasDefault = false;
        foreach ($accounts as $acct) {
            if ($acct['is_default']) {
                $hasDefault = true;
                break;
            }
        }
        if (!$hasDefault && !empty($accounts)) {
            $accounts[0]['is_default'] = true;
        }

        $this->saveAccounts($platformId, $accounts);
    }

    // ==================== Quote Bank UI ====================

    private function buildQuoteBankUI(): string
    {
        require_once $this->directory . 'SmpPoster.php';
        $poster = new SmpPoster($this->directory);
        $bank = $poster->getQuoteBank();

        $today = date('Y-m-d');
        $defaultStart = date('Y-m-d', strtotime('+1 day'));
        $totalQuotes = count($bank);
        $libraryCount = $poster->syncQuoteLibrary();
        $pendingCount = 0;
        $postedCount = 0;
        foreach ($bank as $entry) {
            if ($entry['status'] === 'posted') $postedCount++;
            else $pendingCount++;
        }

        $html = '<style>
            .sqb-wrap { margin:10px 0; }
            .sqb-gen-row { display:flex; gap:10px; align-items:center; margin-bottom:14px; flex-wrap:wrap; }
            .sqb-gen-row label { font-weight:500; font-size:13px; color:#555; }
            .sqb-gen-row input { padding:5px 8px; border:1px solid #ccc; border-radius:3px; font-size:13px; }
            .sqb-gen-btn { background:#9c27b0; color:#fff; border:none; padding:8px 20px; border-radius:4px; cursor:pointer; font-size:13px; font-weight:500; }
            .sqb-gen-btn:hover { background:#7b1fa2; }
            .sqb-stats { background:#f5f5f5; padding:8px 14px; border-radius:4px; font-size:13px; color:#555; margin-bottom:10px; }
            .sqb-table { width:100%; border-collapse:collapse; font-size:12px; }
            .sqb-table th { background:#f1f3f4; padding:6px 8px; text-align:left; border-bottom:2px solid #ddd; font-size:11px; position:sticky; top:0; }
            .sqb-table td { padding:6px 8px; border-bottom:1px solid #eee; vertical-align:top; }
            .sqb-table tr:hover { background:#f8f9fa; }
            .sqb-table tr.sqb-posted td { color:#999; }
            .sqb-table tr.sqb-today { background:#e8f5e9 !important; }
            .sqb-table tr.sqb-past td { color:#bbb; }
            .sqb-badge { display:inline-block; padding:1px 6px; border-radius:8px; font-size:10px; font-weight:500; }
            .sqb-badge-pending { background:#fff3cd; color:#856404; }
            .sqb-badge-posted { background:#d4edda; color:#155724; }
            .sqb-badge-today { background:#e8f5e9; color:#2e7d32; }
            .sqb-btn { padding:2px 8px; border:1px solid #ccc; border-radius:3px; background:#fff; cursor:pointer; font-size:11px; }
            .sqb-btn:hover { background:#f0f0f0; }
            .sqb-btn-replace { color:#9c27b0; border-color:#9c27b0; }
            .sqb-btn-replace:hover { background:#f3e5f5; }
            .sqb-btn-edit { color:#1976d2; border-color:#1976d2; }
            .sqb-btn-edit:hover { background:#e3f2fd; }
            .sqb-quote-text { max-width:500px; line-height:1.4; }
            .sqb-edit-area { width:100%; min-height:60px; padding:4px 6px; border:1px solid #ccc; border-radius:3px; font-size:12px; font-family:inherit; resize:vertical; margin-top:4px; display:none; }
        </style>';

        $html .= '<div class="sqb-wrap">';
        $html .= '<p>' . (int)$libraryCount . ' unique quotes in the library. Each quote is held out for ' . SmpPoster::QUOTE_GAP_DAYS . ' full days after use.</p>';

        // Generate controls
        $html .= '<div class="sqb-gen-row">';
        $html .= '<label>Start date:</label>';
        $html .= '<input type="date" name="smp_quote_bank_start" value="' . htmlspecialchars($defaultStart, ENT_QUOTES, 'UTF-8') . '">';
        $html .= '<label>Count:</label>';
        $html .= '<input type="number" name="smp_quote_bank_count" value="500" min="10" max="500" style="width:70px">';
        $html .= '<button type="submit" name="smp_generate_quote_bank" class="sqb-gen-btn" ';
        $html .= 'onclick="return confirm(\'This replaces pending quotes only. Posted history is preserved. Continue?\')">';
        $html .= 'Schedule Library Quotes</button>';
        $html .= '</div>';

        if ($totalQuotes > 0) {
            // Stats
            $html .= '<div class="sqb-stats">';
            $html .= 'Total: <strong>' . $totalQuotes . '</strong> quotes';
            $html .= ' &nbsp;|&nbsp; Pending: <strong>' . $pendingCount . '</strong>';
            $html .= ' &nbsp;|&nbsp; Posted: <strong>' . $postedCount . '</strong>';
            $firstDate = $bank[0]['date'] ?? '?';
            $lastDate = $bank[$totalQuotes - 1]['date'] ?? '?';
            $html .= ' &nbsp;|&nbsp; Range: ' . $firstDate . ' to ' . $lastDate;
            $html .= '</div>';

            // Hidden fields for replace/edit actions
            $html .= '<input type="hidden" name="smp_replace_quote_id" id="sqb_replace_id" value="">';
            $html .= '<input type="hidden" name="smp_edit_quote_id" id="sqb_edit_id" value="">';
            $html .= '<input type="hidden" name="smp_edit_quote_text" id="sqb_edit_text" value="">';

            // Quote table
            $html .= '<div style="max-height:600px;overflow-y:auto;border:1px solid #e0e0e0;border-radius:4px;">';
            $html .= '<table class="sqb-table">';
            $html .= '<thead><tr>';
            $html .= '<th style="width:30px">#</th>';
            $html .= '<th style="width:90px">Date</th>';
            $html .= '<th>Quote</th>';
            $html .= '<th style="width:60px">Status</th>';
            $html .= '<th style="width:120px">Actions</th>';
            $html .= '</tr></thead><tbody>';

            foreach ($bank as $idx => $entry) {
                $entryId = (int)$entry['id'];
                $date = $entry['date'];
                $isToday = ($date === $today);
                $isPast = ($date < $today);
                $isPosted = ($entry['status'] === 'posted');

                $rowClass = '';
                if ($isToday) $rowClass = 'sqb-today';
                elseif ($isPosted) $rowClass = 'sqb-posted';
                elseif ($isPast) $rowClass = 'sqb-past';

                $html .= '<tr class="' . $rowClass . '" id="sqb-row-' . $entryId . '">';
                $html .= '<td>' . ($idx + 1) . '</td>';

                $dayName = date('D', strtotime($date));
                $html .= '<td>' . htmlspecialchars($date, ENT_QUOTES, 'UTF-8') . '<br><small style="color:#888">' . $dayName . '</small></td>';

                $quoteHtml = htmlspecialchars(mb_strimwidth($entry['quote'], 0, 200, '...'), ENT_QUOTES, 'UTF-8');
                $quoteFull = htmlspecialchars($entry['quote'], ENT_QUOTES, 'UTF-8');
                $html .= '<td class="sqb-quote-text">';
                $html .= '<span class="sqb-quote-display-' . $entryId . '" title="' . $quoteFull . '">' . $quoteHtml . '</span>';
                $html .= '<textarea class="sqb-edit-area" id="sqb-edit-area-' . $entryId . '">' . $quoteFull . '</textarea>';
                $html .= '</td>';

                // Status badge
                $html .= '<td>';
                if ($isToday) {
                    $html .= '<span class="sqb-badge sqb-badge-today">Today</span>';
                } elseif ($isPosted) {
                    $html .= '<span class="sqb-badge sqb-badge-posted">Posted</span>';
                } else {
                    $html .= '<span class="sqb-badge sqb-badge-pending">Pending</span>';
                }
                $html .= '</td>';

                // Actions
                $html .= '<td>';
                $html .= '<button type="submit" name="smp_replace_quote" value="1" class="sqb-btn sqb-btn-replace" ';
                $html .= 'onclick="document.getElementById(\'sqb_replace_id\').value=' . $entryId . ';return confirm(\'Replace this quote with a new AI-generated one?\')" ';
                $html .= 'title="Replace with new AI quote">Replace</button> ';
                $html .= '<button type="button" class="sqb-btn sqb-btn-edit" onclick="sqbToggleEdit(' . $entryId . ')" title="Edit manually">Edit</button>';
                $html .= '</td>';
                $html .= '</tr>';
            }

            $html .= '</tbody></table>';
            $html .= '</div>';

            // JavaScript
            $html .= '<script>
            function sqbToggleEdit(id) {
                var area = document.getElementById("sqb-edit-area-" + id);
                var display = document.querySelector(".sqb-quote-display-" + id);
                if (area.style.display === "none" || area.style.display === "") {
                    area.style.display = "block";
                    display.style.display = "none";
                    area.focus();
                    // Add save on blur
                    area.onblur = function() {
                        var newText = area.value.trim();
                        if (newText && newText !== display.textContent) {
                            document.getElementById("sqb_edit_id").value = id;
                            document.getElementById("sqb_edit_text").value = newText;
                            // Submit the form
                            var btn = document.createElement("input");
                            btn.type = "hidden";
                            btn.name = "smp_edit_quote";
                            btn.value = "1";
                            area.closest("form").appendChild(btn);
                            area.closest("form").submit();
                        } else {
                            area.style.display = "none";
                            display.style.display = "";
                        }
                    };
                } else {
                    area.style.display = "none";
                    display.style.display = "";
                }
            }
            </script>';
        } else {
            $html .= '<p style="color:#999;font-size:13px;">No quotes in the bank. Click "Generate Quote Bank" to create quotes scheduled for the next 100 days.</p>';
        }

        $html .= '</div>';
        return $html;
    }

    private static function getDefaultTemplateHtml(): string
    {
        return '<!DOCTYPE html>
<html><head><meta charset="utf-8">
<link rel="stylesheet" href="{{KATEX_CSS}}">
<style>{{CSS}}</style></head><body>
<div class="accent-bar"></div>
<div class="watermark">{{SITE_NAME}}</div>
<div class="header">{{LOGO}}</div>
<div class="badge"><span>QUESTION OF THE DAY</span></div>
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

    private static function getDefaultCssLight(): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:#ffffff;font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#1a1a2e;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,#2563EB,#3B82F6,#60A5FA)}
.watermark{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-30deg);font-size:132px;font-weight:900;color:rgba(0,0,0,0.03);white-space:nowrap;pointer-events:none;z-index:0;letter-spacing:4px}
.header{text-align:center;padding:20px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto}
.badge{text-align:center;margin-bottom:12px;position:relative;z-index:1}
.badge span{display:inline-block;background:#2563EB;color:#fff;font-size:22px;font-weight:700;letter-spacing:2.5px;padding:7px 26px;border-radius:20px}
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
.katex-display{margin:0.2em 0!important}';
    }

    private static function getDefaultCssDark(): string
    {
        return '*{margin:0;padding:0;box-sizing:border-box}
body{width:{{WIDTH}}px;height:{{HEIGHT}}px;background:#0f172a;font-family:"Segoe UI","DejaVu Sans",Arial,sans-serif;color:#e2e8f0;position:relative;overflow:hidden}
.accent-bar{position:absolute;top:0;left:0;right:0;height:5px;background:linear-gradient(90deg,#6366f1,#8b5cf6,#a78bfa)}
.watermark{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-30deg);font-size:132px;font-weight:900;color:rgba(255,255,255,0.03);white-space:nowrap;pointer-events:none;z-index:0;letter-spacing:4px}
.header{text-align:center;padding:20px 50px 0;position:relative;z-index:1}
.header .logo{height:40px;width:auto;margin-bottom:8px;display:block;margin-left:auto;margin-right:auto;filter:invert(1) brightness(1.2)}
.badge{text-align:center;margin-bottom:12px;position:relative;z-index:1}
.badge span{display:inline-block;background:#6366f1;color:#fff;font-size:22px;font-weight:700;letter-spacing:2.5px;padding:7px 26px;border-radius:20px}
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
.katex-display{margin:0.2em 0!important}';
    }

    // ======================== Quote defaults ========================

    private static function getDefaultQuoteCss(): string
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

    private static function getDefaultQuoteCssDark(): string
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

    private static function getDefaultQuoteTemplateHtml(): string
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

    // ======================== Exam defaults ========================

    private static function getDefaultExamCss(): string
    {
        require_once __DIR__ . '/SmpImageGenerator.php';
        return SmpImageGenerator::getDefaultExamCss();
    }

    private static function getDefaultExamCssDark(): string
    {
        require_once __DIR__ . '/SmpImageGenerator.php';
        return SmpImageGenerator::getDefaultExamCssDark();
    }

    private static function getDefaultExamTemplateHtml(): string
    {
        require_once __DIR__ . '/SmpImageGenerator.php';
        return SmpImageGenerator::getDefaultExamTemplate();
    }

    // ======================== Job defaults ========================

    private static function getDefaultJobCss(): string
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

    private static function getDefaultJobCssDark(): string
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

    private static function getDefaultJobTemplateHtml(): string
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

    /**
     * Build an iframe-based preview that renders the actual template+CSS scaled down.
     */
    private function buildIframePreview(string $id, string $template, string $css, array $replacements, int $displaySize, bool $visible = true, string $label = ''): string
    {
        $imgW = (int)(qa_opt(SmpConstants::OPT_IMAGE_WIDTH) ?: 1080);
        $imgH = (int)(qa_opt(SmpConstants::OPT_IMAGE_HEIGHT) ?: 1080);
        $css = str_replace(['{{WIDTH}}', '{{HEIGHT}}'], [$imgW, $imgH], $css);
        $replacements['{{CSS}}'] = $css;
        $html = str_replace(array_keys($replacements), array_values($replacements), $template);
        // Remove KaTeX CSS link (not available in iframe preview)
        $html = preg_replace('/<link[^>]*href="[^"]*"[^>]*>/', '', $html);

        $scale = round($displaySize / $imgW, 4);
        $scaledH = (int)round($imgH * $scale);
        $display = $visible ? 'inline-block' : 'none';

        // Inject scaling CSS inside the HTML so the iframe can be at display size
        $scaleStyle = '<style>html{overflow:hidden!important}body{transform:scale(' . $scale . ')!important;transform-origin:top left!important}</style>';
        $html = str_replace('</head>', $scaleStyle . '</head>', $html);

        $srcdoc = htmlspecialchars($html, ENT_QUOTES, 'UTF-8');

        $labelHtml = $label ? '<div style="text-align:center;font-size:11px;font-weight:600;color:#666;margin-bottom:4px;">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</div>' : '';

        return '<div id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '" style="margin:8px 0;display:' . $display . '">'
            . $labelHtml
            . '<div style="border-radius:8px;overflow:hidden;width:' . $displaySize . 'px;height:' . $scaledH . 'px;box-shadow:0 2px 12px rgba(0,0,0,.15);">'
            . '<iframe id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '-iframe" srcdoc="' . $srcdoc . '" style="width:' . $displaySize . 'px;height:' . $scaledH . 'px;border:none;" sandbox="allow-same-origin"></iframe>'
            . '</div></div>';
    }
}
