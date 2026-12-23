<?php

/*
	Addon PiPup (pipup_play) for app_player
	Shows media in a PiPup popup on an Android device (mhoogenbosch/PiPup fork, sound field).
	Sending is done by modules/terminals/tts/pipup.addon.php.
*/

include_once(DIR_MODULES . 'terminals/pipup_lang.inc.php');

class pipup_play extends app_player_addon
{

    // Constructor
    function __construct($terminal)
    {
        include_once(DIR_MODULES . 'terminals/tts/pipup.addon.php');
        $this->title = pipupLang('PIPUP_PLAY_TITLE');
        $this->description = pipupLang('PIPUP_PLAY_DESC')
            . '<style>#pipup_play_description > p:last-child{margin-bottom:2px}</style>'
            . '<details style="margin:4px 0 10px"><summary style="cursor:pointer;display:list-item">' . pipupLang('PIPUP_MORE') . '</summary>'
            . pipupLang('PIPUP_PLAY_MORE')
            . '</details>';
        parent::__construct($terminal);
    }

    function settingsFields()
    {
        return array(
            array('NAME' => 'PLAYER_PORT', 'TITLE' => pipupLang('PIPUP_PORT'), 'HINT' => pipupLang('PIPUP_PLAY_PORT_HINT')),
        );
    }

    function play($input)
    {
        $this->reset_properties();
        $input = trim((string)$input);
        if ($input === '') {
            $this->success = FALSE;
            $this->message = 'Input is missing!';
            return $this->success;
        }

        $pipup = $this->pipup();
        $type = $this->mediaType($input);

        if (preg_match('/^(rtsp|rtsps|rtmp):\/\//i', $input)) {
            $url = $input;
        } else {
            $url = $pipup->fileUrl($input);
        }
        if ($url === false) {
            $this->success = FALSE;
            $this->message = 'Cannot build URL for ' . $input . ' (file must be inside web root, or pass a URL)';
            return $this->success;
        }

        $local = $pipup->localPath($input);
        $seconds = 0;
        if ($local !== false && ($type == 'audio' || $type == 'video')) {
            $seconds = $pipup->mediaSeconds($local);
        }

        switch ($type) {
            case 'image':
                $ok = $this->send($pipup, 'sendImage', array(($local !== false) ? $local : $url, '', '🖼', 480, 30));
                break;
            case 'svg':
                $ok = $this->send($pipup, 'sendWebImage', array(($local !== false) ? $local : $url, '', '🖼', 300, 30));
                break;
            case 'video':
            case 'whep':
            case 'web':
                $options = array('width' => 640, 'duration' => ($seconds > 0) ? $seconds + 2 : 60, 'muted' => false);
                if ($type == 'web') {
                    $options['height'] = 360;
                }
                $options['id'] = 'play_' . md5($url);
                if ($type == 'video' && $local !== false) {
                    $ok = $this->send($pipup, 'sendVideo', array($url, '', '▶', $type, $options));
                } else {
                    $ok = $pipup->sendVideo($url, '', '▶', $type, $options);
                }
                break;
            default: // audio
                $ok = $this->send($pipup, 'sendSound', array($url, '', '', ($seconds > 0) ? $seconds + 2 : 15));
        }

        if ($ok) {
            $this->success = TRUE;
            $this->message = 'OK (' . $type . ')';
        } else {
            $this->success = FALSE;
            $this->message = 'PiPup did not accept ' . $type . ' (see cms/debmes, channel terminals)';
        }
        return $this->success;
    }

    function stop()
    {
        $this->reset_properties();
        $this->success = (bool)$this->pipup()->cancelAll();
        $this->message = $this->success ? 'OK' : 'PiPup did not accept cancel';
        return $this->success;
    }

    private function send($pipup, $method, $args)
    {
        if (is_array($this->terminal) && !empty($this->terminal['ID']) && isset($this->terminal['TTS_TYPE'])
            && $this->terminal['TTS_TYPE'] == 'pipup') {
            include_once(DIR_MODULES . 'terminals/terminals.class.php');
            if (function_exists('terminalsQueueCall')) {
                return terminalsQueueCall($this->terminal, $method, $args, array('busy' => 0));
            }
        }
        return call_user_func_array(array($pipup, $method), $args);
    }

    private function pipup()
    {
        include_once(DIR_MODULES . 'terminals/tts_addon.class.php');
        include_once(DIR_MODULES . 'terminals/tts/pipup.addon.php');
        return new pipup($this->terminal);
    }

    private function mediaType($input)
    {
        if (preg_match('/^(rtsp|rtsps|rtmp):\/\//i', $input)) {
            return 'video';
        }
        if (stripos($input, '/api/webrtc') !== false) {
            return 'whep'; // go2rtc
        }
        $path = (string)parse_url($input, PHP_URL_PATH);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, array('mp3', 'wav', 'ogg', 'oga', 'opus', 'm4a', 'aac', 'flac'), true)) {
            return 'audio';
        }
        if (in_array($ext, array('mp4', 'mkv', 'webm', 'mov', 'avi', 'm3u8', 'ts', 'mpd'), true)) {
            return 'video';
        }
        if (in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'), true)) {
            return 'image';
        }
        if ($ext == 'svg') {
            return 'svg';
        }
        if (preg_match('/^https?:\/\//i', $input) && in_array($ext, array('', 'html', 'htm', 'php', 'cgi', 'mjpg', 'mjpeg'), true)) {
            return 'web';
        }
        return 'audio';
    }
}
