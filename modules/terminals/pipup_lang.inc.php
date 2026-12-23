<?php

if (!function_exists('pipupLang')) {
    function pipupLang($key)
    {
        static $dictionary = null;
        if ($dictionary === null) {
            $dictionary = array();
            $files = array('default');
            if (defined('SETTINGS_SITE_LANGUAGE') && SETTINGS_SITE_LANGUAGE != '') {
                $files[] = SETTINGS_SITE_LANGUAGE;
            }
            foreach ($files as $name) {
                $file = ROOT . 'languages/pipup_' . $name . '.php';
                if (file_exists($file)) {
                    $dictionary = array_merge($dictionary, (array)include($file));
                }
            }
        }
        return isset($dictionary[$key]) ? $dictionary[$key] : $key;
    }
}

if (!function_exists('pipupSignalField')) {
    function pipupSignalField()
    {
        $options = array('' => pipupLang('PIPUP_NONE'));
        foreach ((array)@scandir(ROOT . 'cms/sounds') as $file) {
            if (preg_match('/\.(mp3|wav|ogg)$/i', $file)) {
                $options['cms/sounds/' . $file] = $file;
            }
        }
        return array('NAME' => 'SIGNAL', 'TITLE' => pipupLang('PIPUP_SIGNAL'), 'TYPE' => 'select', 'OPTIONS' => $options);
    }
}
