<?php

include_once(DIR_MODULES . 'terminals/pipup_lang.inc.php');

class pipup extends tts_addon
{
    public $title = 'PiPup';
    public $description = '';

    const DEFAULT_PORT = 7979;
    const SCREEN_SLEEP_WITHIN = 900;
    const DURATION_MAX = 60;
    const LOOK_DEFAULTS = array(
        'position' => 0,
        'titleColor' => '#0066cc',
        'titleSize' => 20,
        'messageColor' => '#000000',
        'messageSize' => 14,
        'backgroundColor' => '#ffffff',
    );

    private $deviceStateCache = null;

    function __construct($terminal)
    {
        $this->title = 'PiPup';
        $this->description = pipupLang('PIPUP_DESC_PIPUP') . ' ' . pipupLang('PIPUP_DESC_SIGNAL');
        parent::__construct($terminal);
    }

    function settingsFields()
    {
        $voices = array('' => pipupLang('PIPUP_VOICE_ANY'));
        foreach (self::voiceLabels() as $voice) {
            $voices[$voice['label']] = $voice['title'] . ' — ' . $voice['count'] . ' ' . pipupLang('PIPUP_IN_CACHE');
        }
        $voices['device'] = pipupLang('PIPUP_VOICE_DEVICE');
        return array(
            array('NAME' => 'PORT', 'TITLE' => pipupLang('PIPUP_PORT'), 'HINT' => pipupLang('PIPUP_PORT_HINT')),
            array('NAME' => 'VOLUME', 'TITLE' => pipupLang('PIPUP_MESSAGE_VOLUME'), 'TYPE' => 'number',
                'HINT' => pipupLang('PIPUP_VOLUME_HINT')),
            array('NAME' => 'VOICE', 'TITLE' => pipupLang('PIPUP_VOICE'), 'TYPE' => 'combo', 'OPTIONS' => $voices,
                'DEFAULT' => isset($this->terminal['PLAYER_USERNAME']) ? (string)$this->terminal['PLAYER_USERNAME'] : '',
                'HINT' => pipupLang('PIPUP_VOICE_HINT')),
            pipupSignalField(),
            array('NAME' => 'WAKE_LEVEL', 'TITLE' => pipupLang('PIPUP_WAKE_LEVEL'), 'TYPE' => 'number',
                'HINT' => pipupLang('PIPUP_WAKE_LEVEL_HINT')),
            array('NAME' => 'SLEEP_AFTER', 'TITLE' => pipupLang('PIPUP_SLEEP_AFTER'), 'TYPE' => 'checkbox'),
            array('NAME' => 'CAMERA_FORMAT', 'TITLE' => pipupLang('PIPUP_CAMERA_FORMAT'), 'TYPE' => 'select',
                'OPTIONS' => array('rtsp' => 'RTSP', 'webrtc' => pipupLang('PIPUP_CAMERA_WEBRTC'))),
            array('NAME' => 'POSITION', 'TITLE' => pipupLang('PIPUP_POSITION'), 'TYPE' => 'select', 'OPTIONS' => array(
                '0' => pipupLang('PIPUP_POS_TOP_RIGHT'),
                '1' => pipupLang('PIPUP_POS_TOP_LEFT'),
                '2' => pipupLang('PIPUP_POS_BOTTOM_RIGHT'),
                '3' => pipupLang('PIPUP_POS_BOTTOM_LEFT'),
                '4' => pipupLang('PIPUP_POS_CENTER'))),
            array('NAME' => 'TITLE_COLOR', 'TITLE' => pipupLang('PIPUP_TITLE_COLOR'), 'HINT' => self::LOOK_DEFAULTS['titleColor']),
            array('NAME' => 'MESSAGE_COLOR', 'TITLE' => pipupLang('PIPUP_MESSAGE_COLOR'), 'HINT' => self::LOOK_DEFAULTS['messageColor']),
            array('NAME' => 'BACKGROUND_COLOR', 'TITLE' => pipupLang('PIPUP_BACKGROUND_COLOR'), 'HINT' => self::LOOK_DEFAULTS['backgroundColor']),
            array('NAME' => 'TITLE_SIZE', 'TITLE' => pipupLang('PIPUP_TITLE_SIZE'), 'TYPE' => 'number', 'HINT' => (string)self::LOOK_DEFAULTS['titleSize']),
            array('NAME' => 'MESSAGE_SIZE', 'TITLE' => pipupLang('PIPUP_MESSAGE_SIZE'), 'TYPE' => 'number', 'HINT' => (string)self::LOOK_DEFAULTS['messageSize']),
            array('NAME' => 'DURATION_MAX', 'TITLE' => pipupLang('PIPUP_DURATION_MAX'), 'TYPE' => 'number', 'HINT' => (string)self::DURATION_MAX),
            array('NAME' => 'SLEEP_WITHIN', 'TITLE' => pipupLang('PIPUP_SLEEP_WITHIN'), 'TYPE' => 'number', 'HINT' => (string)self::SCREEN_SLEEP_WITHIN),
        );
    }

    function setting($name)
    {
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        return isset($settings[$name]) ? trim((string)$settings[$name]) : '';
    }

    function lookParams()
    {
        $look = self::LOOK_DEFAULTS;
        $position = $this->setting('POSITION');
        $look['position'] = ($position !== '' && $position >= 0 && $position <= 4) ? (int)$position : 0;
        foreach (array('titleColor' => 'TITLE_COLOR', 'messageColor' => 'MESSAGE_COLOR', 'backgroundColor' => 'BACKGROUND_COLOR') as $key => $name) {
            if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $this->setting($name))) {
                $look[$key] = $this->setting($name);
            }
        }
        foreach (array('titleSize' => 'TITLE_SIZE', 'messageSize' => 'MESSAGE_SIZE') as $key => $name) {
            $size = (int)$this->setting($name);
            if ($size >= 8 && $size <= 120) {
                $look[$key] = $size;
            }
        }
        return $look;
    }

    function sleepWithin()
    {
        $seconds = (int)$this->setting('SLEEP_WITHIN');
        return ($seconds > 0) ? $seconds : self::SCREEN_SLEEP_WITHIN;
    }

    function cameraFormat()
    {
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        return (isset($settings['CAMERA_FORMAT']) && $settings['CAMERA_FORMAT'] == 'webrtc') ? 'webrtc' : 'rtsp';
    }


    function deviceState($fresh = false)
    {
        if ($this->deviceStateCache !== null && !$fresh) {
            return $this->deviceStateCache ?: null;
        }
        $this->deviceStateCache = false;
        $url = $this->notifyUrl('/state');
        if ($url === false) {
            return null;
        }
        $ch = curl_init($url);
        $body = '';
        $httpCode = $this->doRequest($ch, $error, 3, $body);
        $data = ($httpCode === 200) ? json_decode($body, true) : null;
        if (!is_array($data) || !array_key_exists('screenOn', $data)) {
            return null;
        }
        $this->deviceStateCache = $data;
        return $data;
    }

    function screenState($fresh = false)
    {
        $state = $this->deviceState($fresh);
        if ($state === null) {
            return null;
        }
        $power = (isset($state['power']) && is_array($state['power'])) ? $state['power'] : array();
        $on = !empty($state['screenOn']);
        $dreaming = !empty($state['dreaming']);
        return array(
            'visible' => $on && !$dreaming,
            'on' => $on,
            'dreaming' => $dreaming,
            'can_wake' => !isset($power['canWake']) || !empty($power['canWake']),
            'can_sleep' => !empty($power['canSleep']),
        );
    }

    function screen($state = 'on')
    {
        if (!in_array($state, array('on', 'off', 'toggle'), true)) {
            return 0;
        }
        if ($state === 'on' && $this->wakeKey()) {
            return 1;
        }
        $url = $this->notifyUrl('/power?state=' . $state);
        if ($url === false) {
            return 0;
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '');
        $httpCode = $this->doRequest($ch, $error, 4);
        $this->deviceStateCache = null;
        if ($httpCode !== 200) {
            DebMes("PiPup: screen $state at $url failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }
        DebMes("PiPup: screen $state at $url", 'terminals');
        return 1;
    }

    private function wakeKey()
    {
        $url = $this->notifyUrl('/key?key=wakeup');
        if ($url === false) {
            return false;
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '');
        $body = '';
        $httpCode = $this->doRequest($ch, $error, 4, $body);
        $this->deviceStateCache = null;
        if ($httpCode !== 200) {
            return false;
        }
        $data = json_decode($body, true);
        if (!is_array($data) || empty($data['screenOn'])) {
            return false;
        }
        DebMes('PiPup: screen woke with /key wakeup at ' . $url, 'terminals');
        return true;
    }

    private function wakeFor($level)
    {
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        $wake = isset($settings['WAKE_LEVEL']) ? trim((string)$settings['WAKE_LEVEL']) : '';
        if ($wake === '' || !is_numeric($wake) || (int)$level < (int)$wake) {
            return;
        }
        $screen = $this->screenState();
        if ($screen === null || $screen['visible'] || !$screen['can_wake']) {
            return;
        }
        if ($this->screen('on') && !empty($this->terminal['ID']) && function_exists('terminalsQueueStateMark')) {
            terminalsQueueStateMark((int)$this->terminal['ID'], 'screen_woke', time());
        }
    }

    function saveState()
    {
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        if (empty($settings['SLEEP_AFTER'])) {
            return array();
        }
        $screen = $this->screenState();
        return ($screen !== null && !$screen['visible']) ? array('screen_off' => 1) : array();
    }

    function restoreState($state)
    {
        if (empty($state['screen_off']) || empty($state['screen_woke']) || time() - (int)$state['screen_woke'] > $this->sleepWithin()) {
            return;
        }
        $screen = $this->screenState(true);
        if ($screen !== null && $screen['visible'] && $screen['can_sleep']) {
            $this->screen('off');
        }
    }

    private function voiceSetting()
    {
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        if (array_key_exists('VOICE', $settings)) {
            return (string)$settings['VOICE'];
        }
        return isset($this->terminal['PLAYER_USERNAME']) ? (string)$this->terminal['PLAYER_USERNAME'] : '';
    }

    private static function voiceLabels()
    {
        $names = array('sanotts' => 'sanoTTS', 'piper_tts' => 'Piper', 'sapi' => 'Windows SAPI',
            'yandex' => pipupLang('PIPUP_YANDEX'), 'google' => 'Google');
        $aliases = array('piper_dict' => 'piper_tts');
        $dir = ROOT . 'cms/cached/voice';
        $counts = array();
        $left = 20000;
        $stack = array($dir);
        while ($stack && $left > 0) {
            $d = array_pop($stack);
            $list = @scandir($d);
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $f) {
                if ($f == '.' || $f == '..' || --$left <= 0) {
                    continue;
                }
                $path = $d . DIRECTORY_SEPARATOR . $f;
                if (is_dir($path)) {
                    if ($d == $dir) {
                        $stack[] = $path;
                    }
                    continue;
                }
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                if (!in_array($ext, array('mp3', 'wav', 'ogg', 'opus', 'm4a', 'aac', 'flac'), true)) {
                    continue;
                }
                $name = strtolower(pathinfo($f, PATHINFO_FILENAME));
                if (!preg_match('/^(?:([a-z0-9_]+?)_)?[0-9a-f]{32}(?:_([a-z0-9_]+))?$/', $name, $m)) {
                    continue;
                }
                $label = !empty($m[1]) ? $m[1] : (isset($m[2]) ? $m[2] : '');
                if (isset($aliases[$label])) {
                    $label = $aliases[$label];
                }
                if ($label !== '') {
                    $counts[$label] = isset($counts[$label]) ? $counts[$label] + 1 : 1;
                }
            }
        }
        arsort($counts);
        $out = array();
        foreach ($counts as $label => $count) {
            $out[] = array('label' => $label, 'title' => isset($names[$label]) ? $names[$label] . ' (' . $label . ')' : $label, 'count' => $count);
        }
        return $out;
    }

    function mediaSeconds($file)
    {
        if (file_exists(DIR_MODULES . 'terminals/terminals_media.inc.php')) {
            include_once DIR_MODULES . 'terminals/terminals_media.inc.php';
        }
        return function_exists('terminalsMediaDuration') ? (int)ceil(terminalsMediaDuration($file)) : 0;
    }

    function useQueue()
    {
        return true;
    }

    function say($phrase, $level = 0)
    {
        $this->wakeFor($level);
        return $this->sendCommand($phrase, pipupLang('PIPUP_NOTIFICATION'), $this->messageId($phrase), $this->deviceVoice());
    }

    function showMessage($phrase, $level = 0, $image = '', $cached_file = '', $sender = '')
    {
        $this->wakeFor($level);
        $title = ($sender != '') ? pipupLang('PIPUP_FROM_PREFIX') . ': ' . $sender : pipupLang('PIPUP_NOTIFICATION');
        $imgUrl = ($image != '') ? $this->fileUrl($image) : false;
        if ($image != '' && $imgUrl === false) {
            DebMes("PiPup: image not found: $image", 'terminals');
        }
        if ($imgUrl === false) {
            if ($cached_file != '') {
                return ($this->deviceVoice() || !$this->engineAllowed($cached_file)) ? 0
                    : $this->soundMessage($phrase, $cached_file, '🔊 ' . $title);
            }
            return $this->sendCommand($phrase, $title, $this->messageId($phrase), $this->deviceVoice());
        }
        $url = $this->notifyUrl('/notify');
        if ($url === false) {
            return 0;
        }
        $data = array(
            'duration' => $this->autoDuration($phrase),
            'title' => $title,
            'message' => (string)$phrase,
            'media' => array('image' => array('uri' => $imgUrl, 'width' => 480)),
        );
        $data = array_merge($data, $this->lookParams());
        $forkFields = array(
            'id' => $this->messageId($phrase),
            'stack' => 'vertical',
        );
        if ($this->deviceVoice()) {
            $forkFields['tts'] = (string)$phrase;
            if (defined('SETTINGS_SITE_LANGUAGE') && SETTINGS_SITE_LANGUAGE != '') {
                $forkFields['ttsLanguage'] = SETTINGS_SITE_LANGUAGE;
            }
        } elseif ($cached_file != '' && $this->engineAllowed($cached_file)) {
            $soundUrl = $this->fileUrl($cached_file);
            if ($soundUrl !== false) {
                $data['sound'] = $soundUrl;
                if ($this->messageVolume() !== null) {
                    $data['soundVolume'] = $this->messageVolume();
                }
                $local = $this->localPath($cached_file);
                if ($local !== false && ($seconds = $this->mediaSeconds($local)) > 0) {
                    $data['duration'] = max($data['duration'], $seconds + 2);
                }
            }
        }
        DebMes("Sending message with image '$image' to " . $url, 'terminals');
        $httpCode = $this->post($url, array_merge($data, $forkFields), $error);
        if ($httpCode === 400) {
            $httpCode = $this->post($url, $data, $error);
        }
        if ($httpCode !== 200) {
            DebMes("PiPup: message with image to $url failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }
        return 1;
    }

    function ask($phrase, $level = 0)
    {
        $this->wakeFor(max((int)$level, 9999));
        return $this->sendCommand($phrase, pipupLang('PIPUP_QUESTION'), $this->messageId($phrase), $this->deviceVoice());
    }

    function sayDevice($phrase, $title = '', $duration = 0)
    {
        return $this->sendCommand($phrase, $title, $this->messageId($phrase), true, $duration);
    }

    public function autoDuration($text)
    {
        $text = (string)$text;
        $len = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        $max = (int)$this->setting('DURATION_MAX');
        return (int)min(($max > 0) ? $max : self::DURATION_MAX, 10 + ceil($len / 15));
    }

    function sayCached($phrase, $level = 0, $cached_file = '')
    {
        return $this->soundMessage($phrase, $cached_file, '🔊 ' . pipupLang('PIPUP_NOTIFICATION'));
    }

    function playFile($file, $level = 0, $title = '', $known = 0)
    {
        $this->wakeFor($level);
        $soundUrl = $this->fileUrl($file);
        if ($soundUrl === false) {
            DebMes("PiPup: sound not found: $file", 'terminals');
            return 0;
        }
        $duration = 5;
        $local = $this->localPath($file);
        if ($known > 0) {
            $duration = max(3, (int)ceil($known) + 2);
        } elseif ($local !== false && ($seconds = $this->mediaSeconds($local)) > 0) {
            $duration = max(3, $seconds + 2);
        }
        return $this->sendSound($soundUrl, '', ($title != '') ? '🔊 ' . $title : '🔊', $duration, $this->messageVolume());
    }

    private function messageVolume()
    {
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        return (isset($settings['VOLUME']) && (int)$settings['VOLUME'] > 0) ? min(100, (int)$settings['VOLUME']) / 100 : null;
    }

    private function soundMessage($phrase, $cached_file, $title)
    {
        if ($this->deviceVoice()) {
            return 0;
        }
        if (!$this->engineAllowed($cached_file)) {
            DebMes('PiPup: skip ' . basename((string)$cached_file) . ' (terminal voice: ' . $this->voiceSetting() . ')', 'terminals');
            return 0;
        }
        $soundUrl = $this->fileUrl($cached_file);
        if ($soundUrl === false) {
            DebMes("PiPup: cannot build URL for cached file '$cached_file'", 'terminals');
            return 0;
        }
        $duration = $this->autoDuration($phrase);
        $local = $this->localPath($cached_file);
        if ($local !== false && ($seconds = $this->mediaSeconds($local)) > 0) {
            $duration = max($duration, $seconds + 2);
        }
        return $this->sendSound($soundUrl, $phrase, $title, $duration, $this->messageVolume(), $this->messageId($phrase));
    }

    private function deviceVoice()
    {
        $filter = strtolower($this->voiceSetting());
        foreach (explode(',', $filter) as $engine) {
            if (trim($engine) === 'device') {
                return true;
            }
        }
        return false;
    }

    private function engineAllowed($cached_file)
    {
        $filter = trim($this->voiceSetting());
        if ($filter === '') {
            return true;
        }
        $name = strtolower(pathinfo((string)$cached_file, PATHINFO_FILENAME));
        foreach (explode(',', $filter) as $engine) {
            $engine = strtolower(trim($engine));
            if ($engine === '') {
                continue;
            }
            $tail = '_' . $engine;
            if (strpos($name, $engine . '_') === 0
                || (strlen($name) > strlen($tail) && substr($name, -strlen($tail)) === $tail)) {
                return true;
            }
        }
        return false;
    }

    private function messageId($phrase)
    {
        $tid = isset($this->terminal['ID']) ? $this->terminal['ID'] : '';
        return 'mdm_' . md5($tid . '|' . (string)$phrase);
    }

    function sendPopup($text, $options = array())
    {
        $options = is_array($options) ? $options : array();
        return $this->sendCommand(
            $text,
            isset($options['title']) ? (string)$options['title'] : '',
            isset($options['id']) ? (string)$options['id'] : '',
            !empty($options['tts']),
            isset($options['duration']) ? (int)$options['duration'] : 0,
            $options
        );
    }

    private function popupFields($options)
    {
        $fields = array();
        if (!is_array($options)) {
            return $fields;
        }
        if (!empty($options['buttons']) && is_array($options['buttons']) && !empty($options['callback'])
            && preg_match('~^https?://~i', (string)$options['callback'])) {
            $buttons = array();
            foreach (array_slice(array_values($options['buttons']), 0, 6) as $button) {
                if (!is_array($button) || !isset($button['id']) || !isset($button['label'])) {
                    continue;
                }
                $item = array('id' => (string)$button['id'], 'label' => (string)$button['label']);
                if (isset($button['keepOpen'])) {
                    $item['keepOpen'] = (bool)$button['keepOpen'];
                }
                $buttons[] = $item;
            }
            if ($buttons) {
                $fields['buttons'] = $buttons;
                $fields['callback'] = (string)$options['callback'];
                if (!empty($options['buttonsKeepOpen'])) {
                    $fields['buttonsKeepOpen'] = true;
                }
            }
        }
        if (isset($options['urgency']) && in_array($options['urgency'], array('info', 'warning', 'critical'), true)) {
            $fields['urgency'] = $options['urgency'];
        }
        if (isset($options['clock']) && is_array($options['clock']) && isset($options['clock']['seconds'])) {
            $fields['clock'] = array(
                'seconds' => max(0, (int)$options['clock']['seconds']),
                'running' => !isset($options['clock']['running']) || (bool)$options['clock']['running'],
            );
            if (isset($options['clock']['maxAhead'])) {
                $fields['clock']['maxAhead'] = min(60, max(0, (int)$options['clock']['maxAhead']));
            }
        }
        if (!empty($options['popupWidth']) && (int)$options['popupWidth'] > 0) {
            $fields['width'] = (int)$options['popupWidth'];
        }
        return $fields;
    }

    function sendCommand($phrase, $title = '', $id = '', $deviceTts = false, $duration = 0, $extra = array())
    {
        if ($title == '') {
            $title = pipupLang('PIPUP_NOTIFICATION');
        }
        if (empty($this->terminal['HOST'])) {
            return 0;
        }
        if (!function_exists('curl_init')) {
            DebMes('PiPup: PHP extension curl is not available', 'terminals');
            return 0;
        }

        $host = $this->hostPort();
        $url = 'http://' . $host . '/notify';

        DebMes("Sending notification '$phrase' to " . $host, 'terminals');

        $data = array(
            'duration' => ((int)$duration > 0) ? (int)$duration : $this->autoDuration($phrase),
            'title' => $title,
            'message' => (string)$phrase,
        );
        $data = array_merge($data, $this->lookParams());

        $forkFields = array(
            'id' => ($id != '') ? (string)$id : 'mdm_' . str_replace('.', '_', uniqid('', true)),
            'stack' => 'vertical',
        );
        if ($deviceTts) {
            $forkFields['tts'] = (string)$phrase;
            if (defined('SETTINGS_SITE_LANGUAGE') && SETTINGS_SITE_LANGUAGE != '') {
                $forkFields['ttsLanguage'] = SETTINGS_SITE_LANGUAGE;
            }
        }

        $forkFields = array_merge($forkFields, $this->popupFields($extra));

        $httpCode = $this->post($url, array_merge($data, $forkFields), $error);
        if ($httpCode === 400) {
            $httpCode = $this->post($url, $data, $error);
        }

        if ($httpCode !== 200) {
            DebMes("PiPup: notify to $host failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }

        return 1;
    }

    function sendImage($image, $text = '', $title = '', $width = 480, $duration = 30)
    {
        if (empty($this->terminal['HOST']) || $image == '') {
            return 0;
        }
        if (!function_exists('curl_init')) {
            DebMes('PiPup: PHP extension curl is not available', 'terminals');
            return 0;
        }
        $host = $this->hostPort();
        $url = 'http://' . $host . '/notify';
        if ($title == '') {
            $title = pipupLang('PIPUP_NOTIFICATION');
        }

        $data = array(
            'duration' => max(1, (int)$duration),
            'title' => $title,
            'message' => (string)$text,
        );
        $data = array_merge($data, $this->lookParams());
        $forkFields = array(
            'id' => 'mdm_' . str_replace('.', '_', uniqid('', true)),
            'stack' => 'vertical',
        );

        if (preg_match('/^https?:\/\//i', $image)) {
            $data['media'] = array('image' => array('uri' => $image, 'width' => (int)$width));
            $multipart = false;
        } elseif (is_file($image) && is_readable($image)) {
            if (!class_exists('CURLFile')) {
                DebMes('PiPup: CURLFile is not available', 'terminals');
                return 0;
            }
            $data['image'] = new CURLFile($image);
            $data['imageWidth'] = (int)$width;
            $multipart = true;
        } else {
            DebMes("PiPup: image not found: $image", 'terminals');
            return 0;
        }

        DebMes("Sending image '$image' to " . $host, 'terminals');

        $httpCode = $this->post($url, array_merge($data, $forkFields), $error, $multipart);
        if ($httpCode === 400) {
            $httpCode = $this->post($url, $data, $error, $multipart);
        }
        if ($httpCode !== 200) {
            DebMes("PiPup: image to $host failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }
        return 1;
    }

    function sendVideo($uri, $text = '', $title = '', $type = 'video', $options = array())
    {
        if (!in_array($type, array('video', 'web', 'whep'), true) || $uri == '') {
            DebMes("PiPup: bad video type or empty uri ($type)", 'terminals');
            return 0;
        }
        if (!is_array($options)) {
            $options = array();
        }
        $url = $this->notifyUrl('/notify');
        if ($url === false) {
            return 0;
        }

        $media = array(
            'uri' => $uri,
            'width' => isset($options['width']) ? (int)$options['width'] : 640,
            'muted' => isset($options['muted']) ? (bool)$options['muted'] : true,
        );
        if (isset($options['height'])) {
            $media['height'] = (int)$options['height'];
        }
        if (!empty($options['poster'])) {
            $media['poster'] = $options['poster'];
        }

        $data = array(
            'duration' => isset($options['duration']) ? (int)$options['duration'] : 30,
            'position' => 0,
            'title' => ($title == '') ? pipupLang('PIPUP_CAMERA') : $title,
            'titleColor' => '#8ab4f8',
            'titleSize' => 20,
            'message' => (string)$text,
            'messageColor' => '#e8eaed',
            'messageSize' => 14,
            'backgroundColor' => '#202124',
            'media' => array($type => $media),
        );
        $forkFields = array(
            'id' => !empty($options['id']) ? (string)$options['id'] : 'mdm_' . str_replace('.', '_', uniqid('', true)),
            'stack' => 'vertical',
        );
        if (!empty($options['liveBadge'])) {
            $forkFields['liveBadge'] = true;
            if (!empty($options['liveBadgeColor'])) {
                $forkFields['liveBadgeColor'] = (string)$options['liveBadgeColor'];
            }
            if (!empty($options['liveBadgePosition'])
                && in_array($options['liveBadgePosition'], array('top_left', 'top_right', 'bottom_left', 'bottom_right'), true)) {
                $forkFields['liveBadgePosition'] = $options['liveBadgePosition'];
            }
        }

        $forkFields = array_merge($forkFields, $this->popupFields($options));

        DebMes("Sending $type '" . (function_exists('terminalsLogSafe') ? terminalsLogSafe($uri) : preg_replace('~//[^/@]+@~', '//***@', $uri))
            . "' to " . $url, 'terminals');
        $httpCode = $this->post($url, array_merge($data, $forkFields), $error);
        if ($httpCode === 400) {
            $httpCode = $this->post($url, $data, $error);
        }
        if ($httpCode !== 200) {
            DebMes("PiPup: $type to $url failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }
        return 1;
    }

    function sendSound($soundUrl, $text = '', $title = '', $duration = 15, $volume = null, $id = '')
    {
        $url = $this->notifyUrl('/notify');
        if ($url === false || $soundUrl == '') {
            return 0;
        }
        $data = array(
            'duration' => max(3, (int)$duration),
            'title' => ($title == '') ? '🔊' : $title,
            'message' => (string)$text,
            'sound' => $soundUrl,
        );
        $data = array_merge($data, $this->lookParams());
        if ($volume !== null) {
            $data['soundVolume'] = max(0, min(1, (float)$volume));
        }
        $forkFields = array(
            'id' => ($id != '') ? (string)$id : 'mdm_' . str_replace('.', '_', uniqid('', true)),
            'stack' => 'vertical',
        );

        DebMes("Sending sound '$soundUrl' to " . $url, 'terminals');
        $httpCode = $this->post($url, array_merge($data, $forkFields), $error);
        if ($httpCode === 400) {
            $httpCode = $this->post($url, $data, $error);
        }
        if ($httpCode !== 200) {
            DebMes("PiPup: sound to $url failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }
        return 1;
    }

    function sendWebImage($image, $text = '', $title = '', $size = 220, $duration = 0, $id = '')
    {
        $imgUrl = $this->fileUrl($image);
        if ($imgUrl === false) {
            DebMes("PiPup: image not found: $image", 'terminals');
            return 0;
        }
        $page = $this->viewerPage();
        if ($page === false) {
            return 0;
        }
        $src = ($this->localPath($image) !== false) ? parse_url($imgUrl, PHP_URL_PATH) : $imgUrl;
        $options = array(
            'width' => (int)$size,
            'height' => (int)$size,
            'duration' => ((int)$duration > 0) ? (int)$duration : $this->autoDuration($text),
        );
        if ($id != '') {
            $options['id'] = $id;
        }
        return $this->sendVideo($page . '?src=' . rawurlencode($src), $text, ($title == '') ? pipupLang('PIPUP_NOTIFICATION') : $title, 'web', $options);
    }

    private function viewerPage()
    {
        $file = ROOT . 'cms/cached/pipup_view.html';
        $html = '<!doctype html><html><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<style>html,body{margin:0;padding:0;width:100%;height:100%;overflow:hidden;background:#fff}'
            . 'img{display:block;width:100%;height:100%;object-fit:contain}</style></head>'
            . '<body><img id="i" alt=""><script>'
            . 'var s=new URLSearchParams(location.search).get("src")||"";'
            . 'if(/^(\/|https?:\/\/)/.test(s))document.getElementById("i").src=s;'
            . '</script></body></html>';
        if (!is_file($file) || file_get_contents($file) !== $html) {
            if (@file_put_contents($file, $html) === false) {
                DebMes("PiPup: cannot write $file", 'terminals');
                return false;
            }
        }
        return $this->fileUrl($file);
    }

    function cancelAll()
    {
        return $this->cancelRequest('/cancel?all=true');
    }

    function cancelMessage($phrase)
    {
        return $this->cancel($this->messageId($phrase));
    }

    function cancel($id = '')
    {
        return $this->cancelRequest('/cancel' . ($id != '' ? '?id=' . rawurlencode($id) : ''));
    }

    private function cancelRequest($path)
    {
        $url = $this->notifyUrl($path);
        if ($url === false) {
            return 0;
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, '');
        $httpCode = $this->doRequest($ch, $error, 4);
        if ($httpCode !== 200) {
            DebMes("PiPup: cancel $url failed (HTTP $httpCode) $error", 'terminals');
            return 0;
        }
        return 1;
    }

    public function localPath($input)
    {
        $input = trim((string)$input);
        if ($input === '' || preg_match('/^[a-z][a-z0-9+.\-]*:\/\//i', $input)) {
            return false;
        }
        $path = $input;
        if (!is_file($path) && is_file(ROOT . ltrim($path, '/'))) {
            $path = ROOT . ltrim($path, '/');
        }
        if (!is_file($path)) {
            return false;
        }
        $real = realpath($path);
        $root = realpath(ROOT);
        if ($real === false || $root === false || strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        return $real;
    }

    public function fileUrl($input)
    {
        $input = trim((string)$input);
        if (preg_match('/^https?:\/\//i', $input)) {
            return $input;
        }
        $real = $this->localPath($input);
        if ($real === false) {
            return false;
        }
        $ip = getLocalIp();
        if (!$ip) {
            return false;
        }
        $port = parse_url(BASE_URL, PHP_URL_PORT);
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen(realpath(ROOT)) + 1));
        $rel = implode('/', array_map('rawurlencode', explode('/', $rel)));
        return 'http://' . $ip . ($port ? ':' . $port : '') . rtrim(ROOTHTML, '/') . '/' . $rel;
    }

    private function hostPort()
    {
        $host = preg_replace('/:\d*$/', '', trim($this->terminal['HOST']));
        $settings = function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'pipup') : array();
        $port = !empty($settings['PORT']) ? (int)$settings['PORT'] : 0;
        if ($port <= 0 || $port > 65535) {
            $port = isset($this->terminal['PLAYER_PORT']) ? (int)$this->terminal['PLAYER_PORT'] : 0;
        }
        return $host . ':' . (($port > 0 && $port < 65536) ? $port : self::DEFAULT_PORT);
    }

    function deviceAddress()
    {
        $parts = explode(':', $this->hostPort());
        return array($parts[0], isset($parts[1]) ? (int)$parts[1] : 0);
    }

    private function notifyUrl($path)
    {
        if (empty($this->terminal['HOST'])) {
            return false;
        }
        if (!function_exists('curl_init')) {
            DebMes('PiPup: PHP extension curl is not available', 'terminals');
            return false;
        }
        $host = $this->hostPort();
        return 'http://' . $host . $path;
    }

    private function post($url, $data, &$error, $multipart = false)
    {
        $error = '';
        if ($multipart) {
            foreach ($data as $k => $v) {
                if (!is_object($v)) {
                    $data[$k] = (string)$v;
                }
            }
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: multipart/form-data; charset=UTF-8'));
            return $this->doRequest($ch, $error, 10);
        }
        $flags = JSON_UNESCAPED_UNICODE;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $postData = json_encode($data, $flags);
        if ($postData === false) {
            $error = 'json_encode failed: ' . json_last_error_msg();
            return 0;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/json; charset=utf-8',
            'Content-Length: ' . strlen($postData),
        ));
        return $this->doRequest($ch, $error, 4);
    }

    private function doRequest($ch, &$error, $timeout, &$body = null)
    {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_TIMEOUT, (int)$timeout);

        $result = curl_exec($ch);
        $body = is_string($result) ? $result : '';
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($result === false) {
            $error = curl_error($ch);
            $httpCode = 0;
        }
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }
        return $httpCode;
    }
}
