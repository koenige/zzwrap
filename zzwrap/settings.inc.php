<?php 

/**
 * zzwrap
 * handling settings
 *
 * – wrap_setting() and helper functions
 * - wrap_cfg_files() and helper functions
 *
 * Part of »Zugzwang Project«
 * https://www.zugzwang.org/modules/zzwrap
 *
 * @author Gustaf Mossakowski <gustaf@koenige.org>
 * @copyright Copyright © 2007-2026 Gustaf Mossakowski
 * @license http://opensource.org/licenses/lgpl-3.0.html LGPL-3.0
 */


/**
 * read or write settings
 *
 * @param string $key
 * @param mixed $value (if set, assign value, if not read value)
 * @param int $login_id (optional, get setting for user)
 * @return mixed
 * @todo support writing of setting per login ID (necessary?)
 * @todo support array structure like setting[subsetting] for $key
 */
function wrap_setting($key, $value = NULL, $login_id = NULL) {
	global $zz_setting;
	// write?
	if (isset($value) AND !isset($login_id)) {
		$value = wrap_setting_parse($value);
		$value = wrap_setting_cfg_list($key, $value);
		if (strstr($key, '['))
			$zz_setting = wrap_setting_key($key, $value, $zz_setting);
		else
			$zz_setting[$key] = $value;
	}
	// read
	return wrap_get_setting($key, $login_id, $value);
}

/**
 * add setting to a list
 *
 * @param string $key
 * @param mixed $value
 */
function wrap_setting_add($key, $value) {
	if (!$value && $value !== '0' && $value !== 0) return;
	if (!is_array(wrap_setting($key)))
		wrap_error([
			'Unable to add value %s to key, it is not an array.',
			['values' => [$key], 'data' => $value]
		], E_USER_WARNING);

	$existing = wrap_setting($key);
	if (is_array($value))
		$existing = array_merge($existing, $value);
	else
		$existing[] = $value;
	wrap_setting($key, $existing);
}

/**
 * delete setting
 *
 * @param string $key
 */
function wrap_setting_delete($key) {
	global $zz_setting;
	unset($zz_setting[$key]);
}

/**
 * check if setting is set by website, configuration or database
 * defaults from settings.cfg do not count
 *
 * @param string $key
 * @return bool
 */
function wrap_setting_is_set($key) {
	global $zz_setting;
	return !is_null(wrap_setting_key_read($zz_setting, $key));
}

/**
 * gets setting from configuration (default: zz_setting)
 *
 * @param string $key
 * @param int $login_id (optional)
 * @param string $set (optional) new value to be set, important for local keys
 * @return mixed $setting (if not found, returns NULL)
 */
function wrap_get_setting($key, $login_id = 0, $set = NULL) {
	global $zz_setting;

	$cfg = wrap_cfg_files('settings');
	if (is_null($set) AND !$login_id AND $value = wrap_setting_local($key, $cfg)) {
		if (!is_null($value)) return $value;
	}

	// check if in settings.cfg
	wrap_setting_log_missing($key, $cfg);

	// setting is set in $zz_setting (from _settings-table or directly)
	// if it is an array, check if all keys are there later
	if (isset($zz_setting[$key]) AND !$login_id
		AND (!is_array($zz_setting[$key]) OR is_numeric(key($zz_setting[$key])))
	) {
		$zz_setting[$key] = wrap_get_setting_prepare($zz_setting[$key], $key, $cfg);
		return $zz_setting[$key];
	}

	// shorthand notation with []?
	$shorthand = wrap_setting_key_read($zz_setting, $key);
	if (isset($shorthand))
		return wrap_get_setting_prepare($shorthand, $key, $cfg);

	// read setting from database
	if (!wrap_db_connection() AND $login_id) {
		$values = wrap_setting_read($key, $login_id);
		if (array_key_exists($key, $values)) {
			return wrap_get_setting_prepare($values[$key], $key, $cfg);
		}
	}

	// default value set in one of the current settings.cfg files?
	if (array_key_exists($key, $cfg) AND !isset($zz_setting[$key])) {
		$default = wrap_get_setting_default($key, $cfg[$key]);
		return wrap_get_setting_prepare($default, $key, $cfg);
	} elseif ($pos = strpos($key, '[') AND array_key_exists(substr($key, 0, $pos), $cfg)) {
		$default = wrap_get_setting_default($key, $cfg[substr($key, 0, $pos)]);
		$sub_key = substr($key, $pos +1, -1);
		if (is_array($default) AND array_key_exists($sub_key, $default)) {
			$default = $default[$sub_key];
			return wrap_get_setting_prepare($default, $key, $cfg);
		}
		// @todo add support for key[sub_key][sub_sub_key] notation
	}

	// check for keys that are arrays
	$my_keys = [];
	foreach ($cfg as $cfg_key => $cfg_value) {
		if (!str_starts_with($cfg_key, $key.'[')) continue;
		$my_keys[] = $cfg_key;
	}

	$return = [];
	foreach ($my_keys as $my_key) {
		$return = array_merge_recursive(
			$return, wrap_setting_key($my_key, wrap_get_setting_default($my_key, $cfg[$my_key]))
		);
	}
	if (!empty($return[$key])) {
		// check if some of the keys have already been set, overwrite these
		if (isset($zz_setting[$key])) {
			$return[$key] = array_merge($return[$key], $zz_setting[$key]);
		}
		return $return[$key];
	} else {
		// no defaults, so return existing settings unchanged
		if (isset($zz_setting[$key])) return $zz_setting[$key];
	}
	return NULL;
}

/**
 * check if a local setting is available
 * ending with `_local`, with `local = 1` in settings.cfg
 *
 * @param string $key
 * @param array $cfg
 * @return mixed
 */
function wrap_setting_local($key, $cfg) {
	global $zz_setting;
	if (empty($zz_setting['local_access'])) return NULL;

	static $keys = [];
	if (in_array($key, $keys)) return NULL; // already tried
	$keys[] = $key;

	$parts = explode('[', $key);
	if (str_ends_with($parts[0], '_local')) return NULL; // is already local
	if (empty($cfg[$parts[0]]['local'])) return NULL;

	$parts[0] .= '_local';
	$new_key = implode('[', $parts);
	$value = wrap_get_setting($new_key);
	if (is_null($value)) return NULL; // value is not set
	wrap_setting($key, $value); // write local value back to normal value
	return $value;
}

/**
 * gets default value from .cfg file
 *
 * @param string $key
 * @param array $params = $cfg[$key]
 * @return mixed $setting (if not found, returns NULL)
 */
function wrap_get_setting_default($key, $params) {
	if (!empty($params['default_from_php_ini']) AND ini_get($params['default_from_php_ini'])) {
		return ini_get($params['default_from_php_ini']);
	} elseif (!empty($params['default_empty_string'])) {
		return '';
	} elseif (!empty($params['default'])) {
		return wrap_setting_parse($params['default']);
	} elseif (!empty($params['default_from_setting'])
		AND !is_null(wrap_setting($params['default_from_setting']))) {
		return wrap_setting($params['default_from_setting']);
	}
	if (!empty($params['default_from_function']) AND function_exists($params['default_from_function'])) {
		return $params['default_from_function']();
	}
	return NULL;
}

/**
 * prepare setting before returning, according to settings.cfg
 *
 * @param mixed $setting
 * @param string $key
 * @param array $cfg
 * @return mixed
 */
function wrap_get_setting_prepare($setting, $key, $cfg) {
	if (!array_key_exists($key, $cfg))
		return wrap_get_setting_prepare_bool($setting, strstr($key, '[', true) ?: $key, $cfg);

	// modules required?
	if (!wrap_setting_modules($key, false)) return NULL;

	// depending on type
	if (!empty($cfg[$key]['type']) AND !is_null($setting))
		switch ($cfg[$key]['type']) {
			case 'bytes': $setting = wrap_byte_to_int($setting); break;
			case 'folder': $setting = wrap_filepath($setting); break;
			case 'int':
				if (!empty($cfg[$key]['list'])) break;
				$setting = intval($setting);
				break;
		}
	
	// list = 1 means values need to be array!
	if (!empty($cfg[$key]['list']) AND !is_array($setting)) {
		if (!empty($cfg[$key]['levels'])) {
			$return = [];
			foreach ($cfg[$key]['levels'] as $level) {
				$return[] = $level;
				if ($level === $setting) break;
			}
			$setting = $return;
		} elseif ($setting) {
			$setting = [$setting];
		} else {
			$setting = [];
		}
	}
	if (!empty($cfg[$key]['languages']) AND is_array($setting)) {
		if (!array_key_exists(wrap_setting('lang'), $setting)) return NULL;
		$setting = $setting[wrap_setting('lang')];
	}
	return wrap_get_setting_prepare_bool($setting, $key, $cfg);
}

/**
 * cast setting to boolean if defined as `type = bool` in settings.cfg
 *
 * @param mixed $setting
 * @param string $key setting key without sub key
 * @param array $cfg
 * @return mixed
 */
function wrap_get_setting_prepare_bool($setting, $key, $cfg) {
	if (($cfg[$key]['type'] ?? '') !== 'bool') return $setting;
	if (!is_scalar($setting)) return $setting;
	return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
}

/**
 * check modules[] from settings.cfg for a setting key
 *
 * @param string $key setting key
 * @param bool $log_error if true, log a notice when a required module is missing
 * @return bool true if no modules[] are defined or all are installed
 */
function wrap_setting_modules($key, $log_error = false) {
	$cfg = wrap_cfg_files('settings');
	if (empty($cfg[$key]['modules'])) return true;
	
	if (is_string($cfg[$key]['modules'])) {
		$modules = [$cfg[$key]['modules']];
	} elseif (is_array($cfg[$key]['modules'])) {
		$modules = $cfg[$key]['modules'];
	} else {
		$modules = [];
	}
	foreach ($modules as $module) {
		if (wrap_package($module)) continue;
		if ($log_error) {
			wrap_error([
				'Setting `%s` requires module(s) %s.',
				['values' => [$key, implode(', ', $modules)]]
			], E_USER_NOTICE);
		}
		return false;
	}
	return true;
}	

/**
 * log missing keys in settings.cfg
 *
 * @param string $key
 * @param array $cfg
 * @return void
 */
function wrap_setting_log_missing($key, $cfg) {
	global $zz_setting;
	static $checked = [];
	static $ignore_packages = null;
	if (is_null($ignore_packages) AND empty($zz_setting['startup'])) {
		$ignore_packages = [];
		$package_cfg = wrap_cfg_files('package', 'custom');
		if ($package_cfg AND !empty($package_cfg['settings_ignore_packages']['default']))
			$ignore_packages = $package_cfg['settings_ignore_packages']['default'];
		$inactive_modules = array_values(array_diff(
			$zz_setting['modules_installed'] ?? [],
			$zz_setting['modules'] ?? []
		));
		if ($inactive_modules)
			$ignore_packages = array_merge($ignore_packages, $inactive_modules);
	}

	if (in_array($key, $checked)) return;
	$checked[] = $key;

	// mod_*_install_date: per module, not all defined in .cfg files
	if (preg_match('/^mod_\w+_install_date$/', $key)) return;

	// first check: full key
	$base_key = $key;
	if (array_key_exists($base_key, $cfg)) return;

	// second check: main key
	if ($pos = strpos($base_key, '[')) {
		$base_key = substr($base_key, 0, $pos);
		if (array_key_exists($base_key, $cfg)) return;
	}

	// third check: sub-keys exist (e.g. key[subkey], key[otherkey] defined but not key itself)
	$prefix = $base_key.'[';
	foreach ($cfg as $cfg_key => $value)
		if (str_starts_with($cfg_key, $prefix)) return;
	
	if ($pos = strpos($base_key, '_')) {
		$package = substr($base_key, 0, $pos);
		if ($ignore_packages AND in_array($package, $ignore_packages)) return;
	}

	if (wrap_setting('setting_log_missing'))
		wrap_error(['Setting `%s` not found in settings.cfg files.', ['values' => [$base_key]]], E_USER_NOTICE);
}

/**
 * check if a setting is stored globally (website_id = 1)
 *
 * @param string $key
 * @return bool
 */
function wrap_setting_cfg_global($key) {
	if (!wrap_setting('multiple_websites')) return false;
	$cfg = wrap_cfg_files('settings');
	return !empty($cfg[$key]['setting_global']);
}

/**
 * write settings to database
 *
 * @param string $key
 * @param string $value
 * @param int $login_id (optional)
 * @param array $settings (optional)
 * @return bool
 */
function wrap_setting_write($key, $value, $login_id = 0, $settings = []) {
	if ($value AND $value !== 'false' AND !wrap_setting_modules($key, true)) return false;

	$existing_setting = wrap_setting_read($key, $login_id);
	if ($existing_setting) {
		// support for keys that are arrays
		$value = wrap_setting_parse($value);
		$value = wrap_setting_cfg_list($key, $value);
		$new_setting = wrap_setting_key($key, $value);
		if ($existing_setting === $new_setting) return false;
		if (is_array($value)) $value = sprintf('[%s]', implode(', ', $value));
		$sql = 'UPDATE /*_PREFIX_*/%s_settings SET setting_value = "%%s" WHERE setting_key = "%%s"';
		if (wrap_setting('multiple_websites') AND !$login_id)
			$sql .= ' AND website_id IN (1, /*_SETTING website_id _*/)';
		$sql = sprintf($sql, $login_id ? 'logins' : '');
		$sql = sprintf($sql, wrap_db_escape($value), wrap_db_escape($key));
		$sql .= wrap_setting_login_id($login_id);
	} elseif ($login_id) {
		$sql = 'INSERT INTO /*_PREFIX_*/logins_settings (setting_value, setting_key, login_id) VALUES ("%s", "%s", %s)';
		$sql = sprintf($sql, wrap_db_escape($value), wrap_db_escape($key), $login_id);
	} else {
		$cfg = wrap_cfg_files('settings');
		$explanation = (in_array($key, array_keys($cfg)) AND !empty($cfg[$key]['description']))
			? sprintf('"%s"', $cfg[$key]['description'])  : 'NULL';
		if (wrap_setting('multiple_websites'))
			$sql = wrap_setting_cfg_global($key)
				? 'INSERT INTO /*_PREFIX_*/_settings (setting_value, setting_key, explanation, website_id) VALUES ("%s", "%s", %s, 1)'
				: 'INSERT INTO /*_PREFIX_*/_settings (setting_value, setting_key, explanation, website_id) VALUES ("%s", "%s", %s, /*_SETTING website_id _*/)';
		else
			$sql = 'INSERT INTO /*_PREFIX_*/_settings (setting_value, setting_key, explanation) VALUES ("%s", "%s", %s)';
		$sql = sprintf($sql, wrap_db_escape($value), wrap_db_escape($key), $explanation);
	}
	$result = wrap_db_query($sql);
	if ($result) {
		if (wrap_include('database', 'zzform') AND empty($settings['no_logging'])) {
			wrap_setting('log_username_default', 'Servant Robot 247');
			zz_db_log($sql, '', $result['id'] ?? false);
			wrap_setting_delete('log_username_default');
		}
		// activate setting
		if (!$login_id) wrap_setting($key, $value);
		return true;
	}

	wrap_error(['Could not change setting. Key: %s, value: %s, login: %s', ['values' => [wrap_html_escape($key), wrap_html_escape($value), $login_id]]]);	
	return false;
}

/**
 * read settings from database
 *
 * @param string $key (* at the end used as wildcard)
 * @param int $login_id (optional)
 * @return array
 */
function wrap_setting_read($key, $login_id = 0) {
	static $settings = [];
	if (array_key_exists($login_id, $settings))
		if (array_key_exists($key, $settings[$login_id]))
			return $settings[$login_id][$key];
	
	if ($login_id)
		$settings_raw = wrap_setting_read_user($key, $login_id);
	else
		$settings_raw = wrap_setting_read_website($key);
	if (!$settings_raw) return [];

	$settings[$login_id][$key] = [];
	foreach ($settings_raw as $skey => $value) {
		$value = wrap_setting_parse($value);
		$value = wrap_setting_cfg_list($skey, $value);
		$settings[$login_id][$key]
			= array_merge_recursive($settings[$login_id][$key], wrap_setting_key($skey, $value));
	}
	return $settings[$login_id][$key];
}

/**
 * query settings from database for a website
 *
 * @param string $key
 * @return array
 */
function wrap_setting_read_website($key) {
	static $table = '';
	if (!$table) {
		$table = wrap_database_table_check('_settings');
		if (!$table) return [];
	}

	if (str_ends_with($key, '*')) {
		$sql = 'SELECT setting_key, setting_value
			FROM /*_PREFIX_*/_settings
			WHERE setting_key LIKE "%s%%"
			AND website_id IN (1, /*_SETTING website_id _*/)';
		$key = substr($key, 0, -1);
	} else {
		$sql = 'SELECT setting_key, setting_value
			FROM /*_PREFIX_*/_settings
			WHERE setting_key = "%s"
			AND website_id IN (1, /*_SETTING website_id _*/)';
	}
	$sql = sprintf($sql, $key);
	return wrap_db_fetch($sql, 'setting_key', 'key/value');
}

/**
 * query settings from database for a user
 *
 * @param string $key
 * @param int $login_id
 * @return array
 */
function wrap_setting_read_user($key, $login_id) {
	static $table = '';
	if (!$table) {
		$table = wrap_database_table_check('logins_settings');
		if (!$table) return [];
	}

	if (str_ends_with($key, '*')) {
		$sql = 'SELECT setting_key, setting_value
			FROM /*_PREFIX_*/logins_settings
			WHERE setting_key LIKE "%s%%"
			AND login_id = %d';
		$key = substr($key, 0, -1).'%';
	} else {
		$sql = 'SELECT setting_key, setting_value
			FROM /*_PREFIX_*/logins_settings
			WHERE setting_key = "%s"
			AND login_id = %d';
	}
	$sql = sprintf($sql, $key, $login_id);
	return wrap_db_fetch($sql, 'setting_key', 'key/value');
}

/**
 * add login_id or not to setting query
 *
 * @param int $login_id (optional)
 * @return string WHERE query part
 */
function wrap_setting_login_id($login_id = 0) {
	if (!$login_id) return '';
	return sprintf(' AND login_id = %d', $login_id);
}

/**
 * sets key/value pairs, key may be array in form of
 * key[subkey], value may be array in form (1, 2, 3)
 *
 * @param string $key
 * @param string $value
 * @param array $settings (existing settings or no settings)
 * @return array
 */
function wrap_setting_key($key, $value, $settings = []) {
	if (!strstr($key, '[')) {
		$settings[$key] = $value;
		return $settings;
	}

	$keys = wrap_setting_key_array($key);
	switch (count($keys)) {
		case 2:
			$settings[$keys[0]][$keys[1]] = $value;
			break;
		case 3:
			$settings[$keys[0]][$keys[1]][$keys[2]] = $value;
			break;
		case 4:
			$settings[$keys[0]][$keys[1]][$keys[2]][$keys[3]] = $value;
			break;
		default:
			wrap_error(['Too many arrays in %s, not implemented.', ['values' => [$key]]], E_USER_ERROR);
	}
	return $settings;
}

/**
 * reads key/value pairs, key may be array in form of key[subkey]
 *
 * @param array $source
 * @param string $key
 * @return mixed
 */
function wrap_setting_key_read($source, $key) {
	if (!strstr($key, '['))
		return $source[$key] ?? NULL;

	$keys = wrap_setting_key_array($key);
	switch (count($keys)) {
		case 2:
			return $source[$keys[0]][$keys[1]] ?? NULL;
		case 3:
			return $source[$keys[0]][$keys[1]][$keys[2]] ?? NULL;
		case 4:
			return $source[$keys[0]][$keys[1]][$keys[2]][$keys[3]] ?? NULL;
		default:
			wrap_error(['Too many arrays in %s, not implemented.', ['values' => [$key]]], E_USER_ERROR);
	}
}

/**
 * change key[subkey][subsubkey] into array key, subkey, subsubkey
 *
 * @param string $key
 * @return array
 */
function wrap_setting_key_array($key) {
	$keys = explode('[', $key);
	foreach ($keys as $index => $key)
		$keys[$index] = rtrim($key, ']');
	return $keys;
}

/**
 * unset a key from an array where the given key is a string that looks like
 * key[value][value2] etc., done via reference
 *
 * example: unset($setting['key[value][value2]']); does, of course, not work
 * so this works like unset($setting['key']['value']['value2']);
 *
 * @param string $key
 * @param array $settings
 * @return array
 */
function wrap_setting_key_unset($key, $settings) {
	$old = wrap_setting_key_array($key);
	if (!count($old)) return $settings;

	$last_key = array_pop($old);
	$temp = &$settings; // reset reference
	foreach ($old as $subkey) {
		// does not exist, nothing to remove?
		if (!isset($temp[$subkey])) return $settings;
		$temp = &$temp[$subkey];
	}
	unset($temp[$last_key]); 
	return $settings;
}

/**
 * parse a setting value: resolve placeholders, constants, escape sequences,
 * query strings
 *
 * @param string $setting
 * @return mixed
 */
function wrap_setting_parse($setting) {
	if (is_array($setting)) {
		foreach ($setting as $index => $value)
			$setting[$index] = wrap_setting_value_placeholder($value);
		return $setting;
	}
	$setting = wrap_setting_value_placeholder($setting);

	// if setting value is a constant, convert it to its numerical value	
	if (preg_match('/^[A-Z_]+$/', $setting) AND defined($setting))
		return constant($setting);

	switch (substr($setting, 0, 1)) {
	case '\\':
		return substr($setting, 1);
	case '?':
	case '&':
		$setting = substr($setting, 1);
		parse_str($setting, $settings);
		return $settings;
	}
	return $setting;
}

/**
 * check if a path from settings.cfg exists (after placeholder expansion)
 *
 * @param string $path
 * @return bool
 */
function wrap_setting_path_exists($path) {
	if (!$path) return false;
	$path = wrap_setting_parse($path);
	if (is_array($path)) $path = reset($path);
	if (!is_string($path) OR $path === '') return false;
	if (preg_match('/\.[a-zA-Z0-9]{1,10}$/', $path)) return is_file($path);
	return is_dir($path);
}

/**
 * parse a setting value, with support for bracket array notation [1, 2, 3]
 *
 * @deprecated use wrap_setting_parse() instead
 * list items inside [] are allowed to be enclosed in "" to preserve spaces
 * @param string $setting
 * @return mixed
 */
function wrap_setting_value($setting) {
	$setting = wrap_setting_parse($setting);
	return wrap_setting_list($setting);
}

/**
 * parse bracket notation [1, 2, 3] into an array
 *
 * list items inside [] are allowed to be enclosed in "" to preserve spaces
 * @param mixed $setting
 * @return mixed
 */
function wrap_setting_list($setting) {
	if (!is_string($setting)) return $setting;
	if (!str_starts_with($setting, '[')) return $setting;
	if (!str_ends_with($setting, ']')) return $setting;
	$setting = substr($setting, 1, -1);
	$settings = explode(',', $setting);
	foreach ($settings as $index => $setting) {
		$settings[$index] = trim($setting);
		if (str_starts_with($settings[$index], '"') AND str_ends_with($settings[$index], '"'))
			$settings[$index] = trim($settings[$index], '"');
	}
	return $settings;
}

/**
 * parse bracket notation for a database setting if list = 1 in .cfg
 *
 * @param string $key setting key
 * @param mixed $value parsed setting value
 * @return mixed
 */
function wrap_setting_cfg_list($key, $value) {
	$cfg = wrap_cfg_files('settings');
	$base_key = $key;
	if ($pos = strpos($base_key, '[')) $base_key = substr($base_key, 0, $pos);
	if (array_key_exists($base_key, $cfg)) {
		if (!empty($cfg[$base_key]['list']))
			return wrap_setting_list($value);
		return $value;
	}
	// check for sub-keys, e. g. http[allowed]
	foreach (array_keys($cfg) as $cfg_key) {
		if (!str_starts_with($cfg_key, $base_key.'[')) continue;
		if (!empty($cfg[$cfg_key]['list']))
			return wrap_setting_list($value);
		return $value;
	}
	wrap_setting_log_missing($key, $cfg);
	return $value;
}

/**
 * parse bracket notation in sub-keys of a parameter
 *
 * only if settings.cfg has subkeys_cfg for this key; sub-keys with list = 1
 * in that .cfg file are parsed with wrap_setting_list()
 * @param string $key top-level parameter key, e. g. zzform
 * @param mixed $value parsed parameter value
 * @return mixed
 */
function wrap_setting_subkeys_list($key, $value) {
	if (!is_array($value)) return $value;
	$cfg = wrap_cfg_files('settings');
	if (empty($cfg[$key]['subkeys_cfg'])) return $value;
	$subkeys_cfg = wrap_cfg_files(basename($cfg[$key]['subkeys_cfg'], '.cfg'));
	if (!$subkeys_cfg) return $value;
	$level = $cfg[$key]['subkeys_level'] ?? 1;
	return wrap_setting_subkeys_list_level($value, $subkeys_cfg, $level);
}

/**
 * walk down to the level where sub-keys from subkeys_cfg start
 *
 * @param array $values
 * @param array $subkeys_cfg
 * @param int $level
 * @return array
 */
function wrap_setting_subkeys_list_level($values, $subkeys_cfg, $level) {
	foreach ($values as $index => $value) {
		if ($level > 1) {
			if (is_array($value))
				$values[$index] = wrap_setting_subkeys_list_level($value, $subkeys_cfg, $level - 1);
			continue;
		}
		$values[$index] = wrap_setting_subkeys_list_value($index, $value, $subkeys_cfg);
	}
	return $values;
}

/**
 * parse one sub-key value if its definition has list = 1
 *
 * @param string $path sub-key path, e. g. identifier[concat]
 * @param mixed $value
 * @param array $subkeys_cfg
 * @return mixed
 */
function wrap_setting_subkeys_list_value($path, $value, $subkeys_cfg) {
	if (is_array($value)) {
		foreach ($value as $index => $sub_value)
			$value[$index] = wrap_setting_subkeys_list_value($path.'['.$index.']', $sub_value, $subkeys_cfg);
		return $value;
	}
	$definition = wrap_setting_subkeys_definition($path, $subkeys_cfg);
	if (empty($definition['list'])) return $value;
	return wrap_setting_list($value);
}

/**
 * definition of a sub-key path
 *
 * try the full path, then with numeric indices as [n], then strip
 * bracket segments from the end until one matches
 * @param string $path
 * @param array $subkeys_cfg
 * @return array
 */
function wrap_setting_subkeys_definition($path, $subkeys_cfg) {
	$candidate = (string) $path;
	while ($candidate !== '') {
		if (array_key_exists($candidate, $subkeys_cfg)) return $subkeys_cfg[$candidate];
		$generic = preg_replace('/\[\d+\]/', '[n]', $candidate);
		if (array_key_exists($generic, $subkeys_cfg)) return $subkeys_cfg[$generic];
		if (!str_contains($candidate, '[')) break;
		$candidate = preg_replace('/\[[^\]]*\]$/', '', $candidate);
	}
	return [];
}

/**
 * check if setting has a setting placeholder in it
 *
 * @param string $string
 * @return string
 */
function wrap_setting_value_placeholder($string) {
	if (!is_string($string)) return $string;
	if (!strstr($string, '%%% setting')) return $string;
	$parts = explode('%%%', $string);
	foreach ($parts as $index => $part) {
		if ($index & 1) {
			$part = trim($part);
			// no setting: ignore and pass through
			if (!str_starts_with($part, 'setting ')) {
				$parts[$index] = '%%% '.$part.' %%%';
				continue;
			}
			$setting = substr($part, 8);
			if (is_null(wrap_setting($setting))) {
				$parts[$index] = '%%% '.$part.' %%%';
				continue;
			}
			$parts[$index] = wrap_setting($setting);
		}
	}
	$string = implode('', $parts);
	return $string;
}

/**
 * write settings from array to $zz_setting
 *
 * @param array $config
 * @return void
 */
function wrap_setting_register($config) {
	global $zz_setting;
	
	foreach ($config as $skey => $value) {
		if (is_array($value) AND reset($value) === '__defaults__') {
			$zz_setting[$skey] = wrap_setting($skey);
			array_shift($value);
		}
		$value = wrap_setting_parse($value);
		$value = wrap_setting_cfg_list($skey, $value);
		$keys_values = wrap_setting_key($skey, $value);
		foreach ($keys_values as $key => $value) {
			if (!is_array($value)) {
				if (!$value OR $value === 'false') $value = false;
				elseif ($value === 'true') $value = true;
			}
			if (empty($zz_setting[$key]) OR !is_array($zz_setting[$key]))
				$zz_setting[$key] = $value;
			else {
				if (!is_array($value)) {
					wrap_error(['Value for setting %s must be an array: %s', ['values' => [$skey, $value]]], E_USER_WARNING);
					$value = [$value];
				}
				$zz_setting[$key] = array_merge_recursive($zz_setting[$key], $value);
			}
		}
	}
}

/**
 * add settings from website if backend is on a different website
 *
 * @return void
 */
function wrap_setting_backend() {
	if (!$backend_website_id = wrap_setting('backend_website_id')) return;
	if ($backend_website_id === wrap_setting('website_id')) return;

	$cfg = wrap_cfg_files('settings');
	foreach ($cfg as $index => $parameters) {
		if (!empty($parameters['backend_for_website'])) continue;
		unset($cfg[$index]);
	}
	if (!$cfg) return;

	$sql = 'SELECT setting_key, setting_value
		FROM /*_PREFIX_*/_settings
		WHERE website_id = /*_SETTING backend_website_id _*/
		AND setting_key IN ("%s")';
	$sql = sprintf($sql, implode('","', array_keys($cfg)));
	$extra_settings = wrap_db_fetch($sql, 'setting_key', 'key/value');
	wrap_setting_register($extra_settings);
}

/**
 * add page parameters to settings
 *
 * whitelist of possible parameters is generated from settings.cfg in modules
 * setting needs page_parameter = 1
 * @param string $params
 * @return bool
 */
function wrap_setting_from_page($params) {
	if (!$params) return false;
	$cfg = wrap_cfg_files('settings');
	
	foreach ($params as $key => $value) {
		if (!array_key_exists($key, $cfg)) continue;
		if (empty($cfg[$key]['page_parameter'])) continue;
		wrap_setting($key, $value);
	}
	return true;
}

/**
 * add table parameters to settings
 *
 * whitelist of possible parameters is generated from settings.cfg in modules
 * setting needs scope = table
 * @param string $scope
 * @param mixed $params
 * @param bool $reset reset values from other functions in each call
 * @return bool
 */
function wrap_setting_from_table($scope, $params, $reset = true) {
	static $unchanged = [];
	$changed = [];
	
	if (!$params) return false;
	if (!is_array($params)) {
		parse_str($params, $params);
		if (!$params) return false;
	}

	$cfg = wrap_cfg_files('settings');
	foreach ($params as $key => $value) {
		if (!array_key_exists($key, $cfg)) continue;
		if (!wrap_setting_from_table_applies($scope, $cfg[$key])) continue;
		if (is_null(wrap_setting($key))) {
			$unchanged[$key] = NULL;
			wrap_setting($key, $value);
			$changed[] = $key;
		} elseif (wrap_setting($key) !== $value) {
			$unchanged[$key] = wrap_setting($key);
			wrap_setting($key, $value);
			$changed[] = $key;
		}
	}
	// multiple calls: change unchanged parameters back to original value
	if ($reset) {
		foreach (array_keys($unchanged) as $key) {
			if (in_array($key, $changed)) continue;
			wrap_setting($key, $unchanged[$key]);
		}
	}
	return true;
}

/*
 * whether a settings.cfg entry applies for wrap_setting_from_table()
 *
 * @param string $scope
 * @param array $config merged settings.cfg line
 * @return bool
 */
function wrap_setting_from_table_applies($scope, array $config) {
	if (empty($config['scope'])) return false;

	$scopes = $config['scope'];
	if (!is_array($scopes)) $scopes = [$scopes];

	if ($scope === 'categories') {
		return in_array('categories', $scopes, true);
	}
	if (str_contains($scope, '/')) {
		[$scope, $subtree] = explode('/', $scope, 2);
		if ($scope !== 'categories' || $subtree === '') return false;
		if (!in_array('categories', $scopes, true)) return false;
		if (empty($config['subtree'])) return true;
		$subtrees = $config['subtree'];
		if (!is_array($subtrees)) $subtrees = [$subtrees];
		return in_array($subtree, $subtrees, true);
	}

	return in_array($scope, $scopes, true);
}


/**
 * read default settings from .cfg files
 *
 * @param string $type (settings, access, etc.)
 * @param array $settings (optional)
 * @return array
 */
function wrap_cfg_files($type, $settings = []) {
	static $cfg = [];
	static $single_cfg = [];
	static $translated = false;
	global $zz_setting;

	// check if wrap_cfg_files() was called without database connection
	// then translate all config variables read so far

	if (!$translated AND wrap_db_connection() AND $cfg AND !empty($settings['translate'])) {
		foreach (array_keys($cfg) as $this_type) {
			wrap_cfg_translate($cfg[$this_type], $this_type);
		}
		foreach ($single_cfg as $this_type => $this_config) {
			foreach (array_keys($this_config) as $this_module) {
				wrap_cfg_translate($single_cfg[$this_type][$this_module], $this_type);
			}
		}
		$translated = true;
	}
	
	// read data
	if (!empty($zz_setting['startup'])) {
		list($merged, ) = wrap_cfg_files_parse($type, ['startup' => true]);
		return $merged;
	}
	if (empty($cfg[$type]))
		list($cfg[$type], $single_cfg[$type]) = wrap_cfg_files_parse($type);
	if (empty($cfg[$type]))
		return [];

	// return existing values
	if (!empty($settings['package'])) {
		if (!array_key_exists($settings['package'], $single_cfg[$type])) return [];
		return $single_cfg[$type][$settings['package']];
	} elseif (!empty($settings['scope'])) {
		// restrict array to a certain scope, 'website' being implicit default scope
		$cfg_return = $cfg[$type];
		foreach ($cfg_return as $key => $config) {
			if (empty($config['scope'])) {
				if ($settings['scope'] === 'website') continue;
				unset($cfg_return[$key]);
				continue;
			}
			if (in_array($settings['scope'], $config['scope'])) continue;
			unset($cfg_return[$key]);
		}
		return $cfg_return;
	}
	return $cfg[$type];
}

/**
 * get .cfg file metadata
 *
 * @return array
 */
function wrap_cfg_meta() {
	$cfg_files = wrap_collect_files('configuration/cfg.cfg', 'zzwrap');
	return parse_ini_file(reset($cfg_files), true);
}

/**
 * cfg fields with translate = 1 in cfg.cfg, grouped by cfg filename
 *
 * @return array keyed by cfg filename, values are field => translate_pot suffix
 */
function wrap_cfg_translate_fields() {
	static $translate_fields = null;
	if ($translate_fields !== null) return $translate_fields;

	$translate_fields = [];
	$cfg_meta = wrap_cfg_meta();
	foreach ($cfg_meta as $field => $definition) {
		if (empty($definition['translate'])) continue;
		$pot = $definition['translate_pot'] ?? '';
		foreach ($definition['file'] ?? [] as $cfg_file) {
			$translate_fields[$cfg_file][$field] = $pot;
		}
	}
	return $translate_fields;
}

/**
 * parse .cfg files per type
 *
 * @param string $type
 * @param array $settings
 * @return array
 *		array $cfg configuration data indexed by package
 *		array $single_cfg configuration data, all keys in one array
 */
function wrap_cfg_files_parse($type, $settings = []) {
	$search = 'modules/themes/custom';
	if (!empty($settings['startup']))
		$search = '_core';
	$files = wrap_collect_files('configuration/'.$type.'.cfg', $search);
	$file_sets = [$files];
	if ($type === 'access') {
		$route_files = wrap_collect_files('configuration/routes.cfg', $search);
		$file_sets = [$route_files, $files];
	}
	if (!array_filter($file_sets)) return [[], []];

	// get list fields from cfg.cfg
	static $list_fields = [];
	if (!$list_fields) {
		$cfg_meta = wrap_cfg_meta();
		foreach ($cfg_meta as $field => $definition)
			if (!empty($definition['list'])) $list_fields[] = $field;
	}

	$cfg = [];
	foreach ($file_sets as $current_files) {
		foreach ($current_files as $package => $cfg_file) {
			$single_cfg[$package] = parse_ini_file($cfg_file, true);
			foreach ($single_cfg[$package] as $index => $configuration) {
				// ensure list fields are always arrays
				foreach ($list_fields as $field)
					if (isset($configuration[$field]) AND !is_array($configuration[$field]))
						$single_cfg[$package][$index][$field] = [$configuration[$field]];
				$single_cfg[$package][$index]['package'] = $package;
				// local keys?
				if (!empty($configuration['local'])) {
					$index_local = $index.'_local';
					$single_cfg[$package][$index_local] = $single_cfg[$package][$index];
					unset($single_cfg[$package][$index_local]['local']);
					unset($single_cfg[$package][$index_local]['default']);
				}
			}
			
			// might be called before database connection exists
			if (wrap_db_connection()) {
				wrap_cfg_translate($single_cfg[$package], $cfg_file);
			}
			// merge list fields across packages; scalars: later package wins
			foreach ($single_cfg[$package] as $key => $line)
				wrap_cfg_merge_line($cfg, $key, $line, $list_fields);
		}
	}
	return [$cfg, $single_cfg];
}

/**
 * merge one settings.cfg (or other .cfg) section into the combined config
 *
 * list fields from cfg.cfg (subtree, example, default, …) are appended
 * with duplicates removed; other subkeys are overwritten by later packages
 *
 * @param array $cfg merged configuration, changed in place
 * @param string $key setting key
 * @param array $line one section from a single package file
 * @param array $list_fields keys that may hold list values
 * @return void
 */
function wrap_cfg_merge_line(array &$cfg, $key, array $line, array $list_fields) {
	if (!array_key_exists($key, $cfg)) {
		$cfg[$key] = $line;
		return;
	}
	foreach ($line as $subkey => $value) {
		if ($subkey === 'package') continue;
		if ($subkey === 'default' OR in_array($subkey, $list_fields, true)) {
			$cfg[$key][$subkey] = wrap_cfg_merge_list_values(
				$cfg[$key][$subkey] ?? null,
				$value
			);
			continue;
		}
		$cfg[$key][$subkey] = $value;
	}
}

/**
 * merge two list values from settings.cfg metadata fields
 *
 * @param mixed $existing
 * @param mixed $incoming
 * @return mixed
 */
function wrap_cfg_merge_list_values($existing, $incoming) {
	if (!is_array($existing) AND !is_array($incoming)) {
		if ($existing === null OR $existing === '') return $incoming;
		if ($incoming === null OR $incoming === '') return $existing;
		return $incoming;
	}
	$existing_list = wrap_cfg_normalize_list_value($existing);
	$incoming_list = wrap_cfg_normalize_list_value($incoming);
	if (!$existing_list) return $incoming_list ?: $incoming;
	if (!$incoming_list) return $existing_list;
	return array_values(array_unique(array_merge($existing_list, $incoming_list), SORT_REGULAR));
}

/**
 * normalize a settings.cfg list metadata value to a zero-indexed array
 *
 * @param mixed $value
 * @return array
 */
function wrap_cfg_normalize_list_value($value) {
	if ($value === null OR $value === '') return [];
	if (is_array($value)) return array_values($value);
	return [$value];
}

/**
 * translate cfg properties marked with translate = 1 in cfg.cfg
 *
 * @param array $cfg
 * @param string $filename
 * @return array
 */
function wrap_cfg_translate(&$cfg, $filename) {
	if (str_starts_with($filename, '/')) {
		$cfg_file = basename($filename);
		$my_filename = $filename;
	} else {
		$cfg_file = $filename.'.cfg';
		$my_filename = $filename;
	}
	$translate_fields = wrap_cfg_translate_fields()[$cfg_file] ?? [];

	foreach ($cfg as $index => $config) {
		if (!str_starts_with($filename, '/'))
			$my_filename = sprintf('%s/%s/configuration/%s.cfg', wrap_setting('modules_dir'), $config['package'], $filename);
		foreach ($translate_fields as $field => $translate_pot) {
			if (empty($config[$field])) continue;
			if (is_array($config[$field])) continue;
			$cfg[$index][$field] = wrap_text($config[$field], [
				'source' => $my_filename,
				'translate_pot' => $translate_pot
			]);
		}
	}
	return $cfg;
}
