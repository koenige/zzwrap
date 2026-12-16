<?php

/**
 * zzwrap
 * routes and path functions
 *
 * - wrap_routes_read(), wrap_routes_write(), wrap_routes_apply_default_paths(), wrap_routes_path_prepare()
 * - wrap_routes_menu()
 * - wrap_path(), wrap_path_overwrite(), wrap_path_external_route(), wrap_path_website(), wrap_path_fallback(), wrap_path_website_fallback(), wrap_path_placeholder()
 *
 * Part of »Zugzwang Project«
 * https://www.zugzwang.org/modules/zzwrap
 *
 * @author Gustaf Mossakowski <gustaf@koenige.org>
 * @copyright Copyright © 2007-2026 Gustaf Mossakowski
 * @license http://opensource.org/licenses/lgpl-3.0.html LGPL-3.0
 */


/**
 * read routes.json, generate it if it does not exist
 *
 * @param string $site (optional) website domain; NULL = current website
 * @return array
 */
function wrap_routes_read($site = NULL) {
	static $all_routes = [];
	list($site_res, $suffix) = wrap_routes_site($site);
	if (array_key_exists($site_res, $all_routes)) return $all_routes[$site_res];

	$file = wrap_setting('config_dir').'/routes'.$suffix.'.json';
	$lock = wrap_setting('tmp_dir').'/routes-update'.$suffix.'.lock';

	if (!file_exists($file)) {
		wrap_routes_write($site);
	} elseif (!file_exists($lock)
		OR filemtime($lock) < time() - wrap_setting('routes_cache_seconds')) {
		wrap_routes_write($site);
	}

	if (file_exists($file))
		$all_routes[$site_res] = json_decode(file_get_contents($file), true);
	if (empty($all_routes[$site_res]))
		$all_routes[$site_res] = [];
	return $all_routes[$site_res];
}

/**
 * write routes.json
 *
 * @param string $site (optional) website domain; NULL = current website
 * @return void
 */
function wrap_routes_write($site = NULL) {
	list($site, $suffix) = wrap_routes_site($site);
	$lock = wrap_setting('tmp_dir').'/routes-update'.$suffix.'.lock';
	$routes = wrap_cfg_files('routes');
	if (!$routes) { touch($lock); return; }
	if (!wrap_db_connection()) { touch($lock); return; }

	if ($site === wrap_setting('site'))
		$website_id = wrap_setting('website_id');
	else
		$website_id = wrap_id('websites', $site);
	if (!$website_id) { touch($lock); return; }
	$sql = sprintf('SELECT CONCAT(identifier, IF(ending = "none", "", ending)) AS path
			, content, parameters, live
		FROM /*_PREFIX_*/webpages
		WHERE (content LIKE "%%\%%\%%\%%%%" OR parameters LIKE "%%&route=%%")
		AND website_id = %d', $website_id);
	$pages = wrap_db_fetch($sql, '_dummy_', 'numeric');
	if (!$pages) { touch($lock); return; }

	$paths = [];
	foreach ($routes as $key => $route) {
		if (!empty($route['match_parameters']))
			if (wrap_routes_write_params($key, $pages, $paths)) continue;
		$settings = $route['condition_if_setting'] ?? [];
		if (!is_array($settings)) $settings = [$settings];
		foreach ($settings as $setting)
			if (!wrap_setting($setting)) continue 2;
		wrap_routes_write_brick($key, $route, $pages, $paths);
		if (!empty($route['expand']))
			wrap_routes_write_params_expanded($key, $pages, $paths);
	}

	wrap_routes_apply_default_paths($paths, $routes);

	ksort($paths);
	$file = wrap_setting('config_dir').'/routes'.$suffix.'.json';
	$new_content = json_encode($paths, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
	$existing_content = file_exists($file) ? file_get_contents($file) : '';
	if ($new_content !== $existing_content) {
		if (wrap_setting('debug_routes') && file_exists($file)) {
			wrap_routes_debug($file);
		}
		wrap_mkdir(dirname($file));
		file_put_contents($file, $new_content);
	}
	touch($lock);
}

/**
 * Move existing routes*.json to tmp_dir/zzwrap/debug/ before it is replaced.
 *
 * @param string $file Absolute path to routes{$suffix}.json
 * @return void
 */
function wrap_routes_debug($file) {
	$debug_dir = wrap_setting('tmp_dir').'/zzwrap/debug';
	wrap_mkdir($debug_dir);
	$basename = basename($file, '.json');
	$filename = sprintf(
		'%s-%s-%s.json',
		$basename,
		date('Y-m-d\TH-i-s'),
		wrap_random_hash(8)
	);
	$dest = $debug_dir.'/'.$filename;
	if (rename($file, $dest))
		return;
	if (copy($file, $dest))
		unlink($file);
}

/**
 * use per-route `default` from routes.cfg for keys that have no resolved path
 *
 * an empty string marks a route bound to an unpublished webpage and is kept
 *
 * @param array $paths (will be changed)
 * @param array $routes merged routes.cfg
 * @return void
 */
function wrap_routes_apply_default_paths(&$paths, $routes) {
	foreach ($routes as $key => $route) {
		if (empty($route['default'])) continue;
		if (array_key_exists($key, $paths) AND $paths[$key] !== NULL) continue;
		$paths[$key] = $route['default'];
	}
}

/**
 * normalise site and derive file suffix for per-website route files
 *
 * @param string $site (optional) website domain; NULL = current website
 * @return array [$site, $suffix]
 */
function wrap_routes_site($site) {
	// simplest: no multiple websites
	if (!$site AND !wrap_setting('multiple_websites'))
		return [wrap_setting('site'), ''];
	
	// we have multiple websites
	if (!$site)
		$site = wrap_setting('site');
	$suffix = '-'.wrap_config_sitekey($site);
	return [$site, $suffix];
}

/**
 * resolve route from webpages.parameters (e. g. route=login_entry)
 *
 * if only unpublished webpages carry the route, the path is set to ''
 *
 * @param string $key
 * @param array $pages
 * @param array $paths (will be changed)
 * @return bool true if route was handled
 */
function wrap_routes_write_params($key, $pages, &$paths) {
	$unpublished = false;
	foreach ($pages as $page) {
		if (!$page['parameters']) continue;
		parse_str($page['parameters'], $params);
		if (empty($params['route'])) continue;
		if ($params['route'] !== $key) continue;
		if ($page['live'] !== 'yes') {
			$unpublished = true;
			continue;
		}
		$paths[$key] = wrap_routes_path_prepare($page['path'], $key, $page['parameters'] ?? '');
		return true;
	}
	if ($unpublished) $paths[$key] = '';
	return true;
}

/**
 * resolve expanded route from webpages.parameters (e. g. route=contacts_profile[person])
 *
 * a published webpage overrides a path found via brick;
 * an unpublished webpage only yields '' if no path exists yet
 *
 * @param string $key
 * @param array $pages
 * @param array $paths (will be changed)
 * @return void
 */
function wrap_routes_write_params_expanded($key, $pages, &$paths) {
	foreach ($pages as $page) {
		if (!$page['parameters']) continue;
		parse_str($page['parameters'], $params);
		if (empty($params['route'])) continue;
		if (!is_string($params['route'])) continue;
		if (!preg_match('/^'.preg_quote($key, '/').'\[[^\]]+\]$/', $params['route'])) continue;
		$path_key = $params['route'];
		if ($page['live'] !== 'yes') {
			if (!array_key_exists($path_key, $paths)) $paths[$path_key] = '';
			continue;
		}
		$paths[$path_key] = wrap_routes_path_prepare($page['path'], $key, $page['parameters']);
	}
}

/**
 * resolve route from brick in webpage content
 *
 * @param string $key
 * @param array $route
 * @param array $pages
 * @param array $paths (will be changed)
 */
function wrap_routes_write_brick($key, $route, $pages, &$paths) {
	if (empty($route['brick'])) return;
	$brick = $route['brick'];

	$matches = [];
	foreach ($pages as $page) {
		if (!$page['content']) continue;
		$pattern = '%%% '.$brick;
		$pos = strpos($page['content'], $pattern);
		if ($pos === false) continue;
		// remove brick and everything before it, keep local settings until next %%% block
		$page['content'] = substr($page['content'], $pos + strlen($pattern));
		$pos = strpos($page['content'], '%%%');
		if ($pos !== false)
			$page['content'] = substr($page['content'], 0, $pos);
		$page['content'] = trim($page['content']);
		$matches[] = $page;
	}
	if (!$matches) {
		if (str_ends_with($brick, ' *')) {
			$base_regex = preg_quote(substr($brick, 0, -2), '/');
			foreach ($pages as $page) {
				if (!$page['content']) continue;
				if (!preg_match('/%%% '.$base_regex.' (.+?) \*/', $page['content'], $m)) continue;
				$subkey = str_replace(['-', ' '], '_', trim($m[1]));
				if (!$subkey) continue;
				$path = wrap_routes_path_prepare($page['path'], $key, $page['parameters'] ?? '');
				if (!is_array($paths[$key] ?? null))
					$paths[$key] = [];
				if ($page['live'] !== 'yes') {
					if (!array_key_exists($subkey, $paths[$key]))
						$paths[$key][$subkey] = '';
					continue;
				}
				if (array_key_exists($subkey, $paths[$key]) AND $paths[$key][$subkey] !== '')
					$paths[$key][$subkey] = NULL; // no ambiguous paths
				else
					$paths[$key][$subkey] = $path;
			}
		} elseif (str_starts_with($brick, 'tables ')) {
			$path = wrap_path_default($paths['default_tables'] ?? '', substr($brick, strlen('tables ')));
			if ($path) $paths[$key] = $path;
		}
		if (empty($paths[$key])) {
			if (wrap_routes_write_params($key, $pages, $paths)) return;
		}
		return;
	}

	// filter by brick_local_settings
	$params = $route['brick_local_settings'] ?? [];
	$no_params = [];
	foreach ($params as $param_key => $param_value) {
		if ($param_value) continue;
		$no_params[] = $param_key;
		unset($params[$param_key]);
	}
	if ($params) {
		$param_str = http_build_query($params);
		foreach (explode('&', $param_str) as $param) {
			if (!$param) continue;
			// if parameter: only leave pages having this parameter
			foreach ($matches as $index => $match) {
				if ($match['content'] AND strstr($match['content'], $param)) continue;
				unset($matches[$index]);
			}
		}
	}
	foreach ($no_params as $param) {
		// if parameter=0: only leave pages without this parameter
		foreach ($matches as $index => $match) {
			if (!$match['content']) continue;
			if (!strstr($match['content'], $param.'=')) continue;
			unset($matches[$index]);
		}
	}

	// unpublished webpages only yield an empty path if no published webpage matches
	$unpublished = [];
	foreach ($matches as $index => $match) {
		if ($match['live'] === 'yes') continue;
		$unpublished[] = $match;
		unset($matches[$index]);
	}

	if (!empty($route['expand'])) {
		foreach ($matches as $match) {
			$path_key = wrap_routes_expand_key($key, $route['expand'], $match['content']);
			if (!$path_key) continue;
			$path = wrap_routes_path_prepare($match['path'], $key, $match['parameters'] ?? '');
			if ($path_key === $key.'[*]')
				$paths[$path_key] = $path;
			else
				$paths[$path_key] = array_key_exists($path_key, $paths) ? NULL : $path;
		}
		foreach ($unpublished as $match) {
			$path_key = wrap_routes_expand_key($key, $route['expand'], $match['content']);
			if (!$path_key) continue;
			if (array_key_exists($path_key, $paths)) continue;
			$paths[$path_key] = '';
		}
		return;
	}

	if (!$matches AND $unpublished) {
		wrap_routes_write_params($key, $pages, $paths);
		if (!array_key_exists($key, $paths)) $paths[$key] = '';
		return;
	}

	// disambiguation: prefer non-wildcard if brick has no *
	if (count($matches) !== 1 AND !str_ends_with($brick, '*')) {
		foreach ($matches as $index => $match) {
			if ($match['content'] AND ($match['content'] === '*' OR str_starts_with($match['content'], '* ')))
				unset($matches[$index]);
		}
	}
	// disambiguation: prefer exact brick match over brick with parameters
	if (count($matches) > 1) {
		$removes = [];
		foreach ($matches as $index => $match) {
			if ($match['content']) $removes[] = $index;
		}
		if (count($removes) + 1 === count($matches)) {
			foreach ($removes as $index) unset($matches[$index]);
		}
	}

	// multiple matches left after disambiguation
	if (count($matches) !== 1) {
		// fallback for `tables` brick
		$brick = explode(' ', $brick);
		if (count($brick) === 2 AND $brick[0] === 'tables') {
			$path = wrap_path_default($paths['default_tables'] ?? '', $brick[1]);
			if ($path) $paths[$key] = $path;
			return;
		}
		if (wrap_routes_write_params($key, $pages, $paths)) return;
		// ambiguous, do not set a route
		return;
	}

	$match = reset($matches);
	$paths[$key] = wrap_routes_path_prepare($match['path'], $key, $match['parameters'] ?? '');
}

/**
 * get route key for an expanded route, e. g. route[subkey] or route[*]
 *
 * @param string $key
 * @param string $expand name of local setting used as subkey
 * @param string $content brick local settings
 * @return string empty if subkey is empty
 */
function wrap_routes_expand_key($key, $expand, $content) {
	if (!$content) return $key.'[*]';
	if (!preg_match('/'.preg_quote($expand, '/').'=([^\s&]+)/', $content, $matches))
		return $key.'[*]';
	$subkey = str_replace(['-', ' '], '_', trim($matches[1]));
	if (!$subkey) return '';
	return $key.'['.$subkey.']';
}

/**
 * check if there is a default path available
 *
 * @param string $path
 * @param string $key
 * @return string|null
 */
function wrap_path_default($path, $key) {
	if (!is_string($path)) return null;
	if (!$path) return null;
	return sprintf($path, $key);
}

/**
 * prepare route path, optionally append fragment from webpages.parameters route_anchor
 *
 * @param string $path
 * @param string $key
 * @param string|array $parameters (optional) webpages.parameters for route_anchor
 * @return string
 */
function wrap_routes_path_prepare($path, $key, $parameters = '') {
	$path = str_replace('*', '/%s', $path);
	$path = str_replace('//', '/', $path);
	if ($parameters) {
		parse_str($parameters, $params);
		if (!empty($params['route_anchor'])) {
			if (is_array($params['route_anchor'])) {
				if (!empty($params['route_anchor'][$key]))
					$path .= '#'.$params['route_anchor'][$key];
			} else {
				$path .= '#'.$params['route_anchor'];
			}
		}
	}
	return $path;
}

/**
 * Replace the route path wrap_path() uses for $route during this request.
 *
 * Only the path from routes.json is replaced; routes.json stays as it is.
 * wrap_path() still applies access check, placeholders, base and absolute.
 * Literal % in $path must be written as %%. A later call for the same $route
 * replaces the previous value. This also works when no route exists for $route.
 * Without arguments, all overwritten paths are returned.
 *
 * @param string $route (optional) Route name
 * @param string $path (optional) Path or URL with scheme and host, may contain placeholders
 * @return array|string all overwritten paths, or $path after storing it
 */
function wrap_path_overwrite($route = NULL, $path = NULL) {
	static $paths = [];
	if (func_num_args() < 2) return $paths;
	$paths[$route] = $path;
	return $path;
}

/**
 * get a path based on a route, check for access
 *
 * If wrap_path_overwrite() was called for $route in this request, that path
 * is used instead of the one from routes.json.
 *
 * @param string $route Route name (key in routes.json / routes.cfg), or a settings.cfg key with type = external_route.
 * @param mixed $value (optional) Path segments for placeholders; string or array, e.g. ['id'] or 'slug'.
 * @param array $settings (optional) Options:
 *   - check_rights (bool): Check wrap_access($route, detail); default true.
 *   - testing (bool): If true, only test whether the route exists (e.g. for %%% if path route %%%); no "No route found" warning, missing placeholders filled with 'testing'; default false.
 *   - detail (string): Passed to wrap_access($route, $detail) for access detail, e.g. 'restrict_to:123'; default ''.
 *   - hide_missing (bool): If true, do not emit E_USER_WARNING when the route is not found; default false.
 *   - no_base (bool): If set, do not prepend wrap_setting('base') to the path; default false. base is never prepended to a URL with scheme and host.
 *   - absolute (bool): If true, prepend wrap_setting('host_base') when the path is root-relative (/…) but not protocol-relative (//…); default false.
 *   - website_id (int): Owning website for route resolution (e.g. from path brick `resolve=website_id`); enables path_for_website when different from the current site.
 *   - path_website_fallback (bool): Internal flag while resolving wrap_setting('path_website_fallback'); do not set manually.
 * @return string|null|false Path string, or NULL if route not found, or false if access denied.
 */
function wrap_path($route, $value = [], $settings = [], $testing = false, $settings_old = []) {
	// cater for old signature (3rd = check_rights/detail, 4th = testing, 5th = settings)
	if (!is_array($settings)) {
		$third = $settings;
		$settings = [];
		$caller = _wrap_path_deprecation_caller();
		if (is_bool($third)) {
			$settings['check_rights'] = $third;
			wrap_error(sprintf(
				'wrap_path(): boolean as third parameter is deprecated, use wrap_path($route, $value, [\'check_rights\' => %s])%s',
				$third ? 'true' : 'false',
				$caller
			), E_USER_DEPRECATED);
		} elseif (is_string($third)) {
			$settings['detail'] = $third;
			$settings['check_rights'] = true;
			wrap_error('wrap_path(): string as third parameter is deprecated, use wrap_path($route, $value, [\'detail\' => \'...\'])'.$caller, E_USER_DEPRECATED);
		} else {
			$settings['check_rights'] = true;
		}
		$settings['testing'] = $testing;
		if ($settings_old) $settings += $settings_old;
	} else {
		if (func_num_args() >= 4) {
			wrap_error('wrap_path(): 4th and 5th parameters are deprecated, use wrap_path($route, $value, [\'testing\' => ..., ...])'._wrap_path_deprecation_caller(), E_USER_DEPRECATED);
		}
		if ($testing === true) $settings['testing'] = true;
		if ($settings_old) $settings += $settings_old;
	}
	$settings['check_rights'] = $settings['check_rights'] ?? true;
	$settings['testing'] = $settings['testing'] ?? false;
	$settings['detail'] = $settings['detail'] ?? '';
	$settings['absolute'] = !empty($settings['absolute']);

	// resolve from foreign website if path_website_id or website_id is set
	$foreign_website_id = false;
	$path_website_id = $settings['website_id'] ?? wrap_setting('path_website_id');
	if ($path_website_id AND $path_website_id != wrap_setting('website_id')) {
		if (!empty($settings['website_id']))
			$settings['path_for_website'] = true;
		$routes_cfg = wrap_cfg_files('routes');
		if (!empty($routes_cfg[$route]['path_for_website']) OR !empty($settings['path_for_website']))
			$foreign_website_id = $path_website_id;
	}

	if ($foreign_website_id) {
		$site = array_flip(wrap_id('websites', '', 'list'))[$foreign_website_id] ?? '';
		$routes = $site ? wrap_routes_read($site) : [];
	} else {
		$routes = wrap_path_overwrite() + wrap_routes_read();
	}

	if (!array_key_exists($route, $routes)) {
		// fallback: use base[*] when base[subkey] is missing
		// (e.g. contacts_profile[organisation] -> contacts_profile[*])
		$route_fallback = NULL;
		if (preg_match('/^(.+)\[[^\]]+\]$/', $route, $m) && array_key_exists($m[1].'[*]', $routes)) {
			$route_fallback = $m[1].'[*]';
		}
		if ($route_fallback) {
			$route = $route_fallback;
		} else {
			$path = wrap_path_external_route($route, $value, $settings);
			if ($path !== NULL)
				return $path;
			$path = wrap_path_fallback($route, $value, $settings);
			if ($path !== NULL)
				return wrap_path_add_absolute($path, $settings['absolute']);
			$path = wrap_path_website_fallback($route, $value, $settings);
			if ($path !== NULL)
				return $path;
			if (empty($settings['testing']) AND empty($settings['hide_missing']))
				wrap_error(['No route found for `%s`.', ['values' => [$route]]], E_USER_WARNING);
			return NULL;
		}
	}

	// settings and libraries are only known for the current website
	if (!$foreign_website_id AND !wrap_access_applicable($route)) return NULL;

	// check rights
	if ($settings['check_rights'] AND !$foreign_website_id AND !wrap_access($route, $settings['detail'])) return false;

	$path = $routes[$route];
	if (!$path) return '';
	// route has parameterized variants, e. g. news_article[news], news_article[projects]
	// match longest sub-route key prefix (supports slashes in keys, e. g. lsb/nachrichten)
	if (is_array($path)) {
		if (!is_array($value)) $value = [$value];
		$values = implode('/', $value);
		// sub-route keys have hyphens and spaces replaced, see wrap_routes_write_brick()
		$values_key = str_replace(['-', ' '], '_', $values);
		$subkey = '';
		$subpath = '';
		foreach ($path as $key => $route_path) {
			if (!$route_path) continue;
			if ($values_key !== $key && !str_starts_with($values_key, $key.'/')) continue;
			if (strlen($key) <= strlen($subkey)) continue;
			$subkey = $key;
			$subpath = $route_path;
		}
		if (!$subkey) return '';
		$path = $subpath;
		$value = ($values === $subkey) ? [''] : [substr($values, strlen($subkey) + 1)];
	}

	// replace page placeholders with %s
	$path = wrap_path_placeholder($path);
	$required_count = substr_count($path, '%');
	if (!is_array($value)) $value = [$value];
	if (count($value) < $required_count) {
		if (wrap_setting('backend_path'))
			array_unshift($value, wrap_setting('backend_path'));
		if (count($value) < $required_count AND wrap_setting('path_placeholder_function')) {
			$new_value = wrap_setting('path_placeholder_function')();
			if ($new_value) array_unshift($value, $new_value);
		}
		if (count($value) < $required_count) {
			if (!$settings['testing']) return '';
			while (count($value) < $required_count)
				$value[] = 'testing';
		}
	}
	if (count($value) > $required_count AND $required_count === 1)
		$value = [implode('/', $value)];
	$base = !empty($settings['no_base']) ? '' : wrap_setting('base');
	if (parse_url($path, PHP_URL_SCHEME) AND parse_url($path, PHP_URL_HOST))
		$base = '';
	$path = vsprintf($base.$path, $value);
	if (str_ends_with($path, '#')) $path = substr($path, 0, -1);
	if ($foreign_website_id)
		$path = wrap_host_base($foreign_website_id).$path;
	elseif ($website_id = wrap_setting('backend_website_id')
		AND $website_id !== wrap_setting('website_id')) {
		$cfg = wrap_cfg_files('settings');
		if (!empty($cfg[$route]['backend_for_website']))
			$path = wrap_host_base($website_id).$path;
	}
	return wrap_path_add_absolute($path, $settings['absolute']);
}

/**
 * resolve wrap_path() from a setting with type = external_route
 *
 * Used when $route is not a routes.cfg key. The setting value is a sprintf
 * template (often a full https:// URL). No access check, no base / host_base.
 *
 * @param string $route
 * @param mixed $value path placeholder values
 * @param array $settings wrap_path() options (testing)
 * @return string|null interpolated path, '' if the template is empty or
 *     has too few values, NULL if $route is not an external_route
 */
function wrap_path_external_route($route, $value, $settings) {
	$cfg = wrap_cfg_files('settings');
	if (($cfg[$route]['type'] ?? '') !== 'external_route') return NULL;

	$path = wrap_setting($route);
	if (!$path) return '';

	if (!is_array($value)) $value = [$value];
	$required_count = substr_count($path, '%');
	if (count($value) < $required_count) {
		if (empty($settings['testing'])) return '';
		while (count($value) < $required_count)
			$value[] = 'testing';
	}
	return vsprintf($path, $value);
}

/**
 * resolve a route path from another website (temporary path_website_id)
 *
 * @param string $site website domain
 * @param string $route route key (e. g. login_entry)
 * @param array $value (optional) path placeholder values for wrap_path()
 * @param array $settings (optional) same keys as wrap_path(); path_for_website is set automatically
 * @return string|null|false same as wrap_path()
 */
function wrap_path_website($site, $route, $value = [], $settings = []) {
	if (!$website_id = wrap_id('websites', $site)) {
		wrap_error([
			'Calling for path `%s` for non-existent website `%s`.',
			['values' => [$route, $site]]
		]);
		return NULL;
	}

	$settings['path_for_website'] = true;
	$restore = wrap_setting('path_website_id');
	wrap_setting('path_website_id', $website_id);
	$path = wrap_path($route, $value, $settings);
	if (!$restore)
		wrap_setting_delete('path_website_id');
	else
		wrap_setting('path_website_id', $restore);
	return $path;
}

/**
 * Prepend host_base when $absolute and path is root-relative (/…) but not protocol-relative (//…).
 *
 * @param string $path
 * @param bool $absolute
 * @return string
 */
function wrap_path_add_absolute($path, $absolute) {
	if (!$absolute)
		return $path;
	if (!str_starts_with($path, '/'))
		return $path;
	if (str_starts_with($path, '//'))
		return $path;
	return wrap_setting('host_base').$path;
}

/**
 * build path from route config fallback when route is not in routes.json
 *
 * In routes.cfg set fallback_route, fallback_value, and optionally
 * fallback_query (e. g. "?filter[maincategory]=%d") and fallback_id_table
 * (table name for wrap_id(), e. g. categories).
 *
 * @return string|null
 */
function wrap_path_fallback($route, $value, $settings) {
	$cfg = wrap_cfg_files('routes');
	if (empty($cfg[$route]['fallback_route'])) return NULL;
	if (empty($cfg[$route]['fallback_value'])) return NULL;

	$path = wrap_path(
		$cfg[$route]['fallback_route'], $cfg[$route]['fallback_value'], $settings
	);
	if (!$path) {
		// return NULL or false, depending on if path exists or just no rights
		return $path;
	}
	if (empty($cfg[$route]['fallback_query'])) return $path;

	if ($value) {
		$val = is_array($value) ? $value[0] : $value;
	} else {
		$val = '';
	}
	$qs = $cfg[$route]['fallback_query'];
	if (empty($cfg[$route]['fallback_id_table']))
		$qs = sprintf($qs, $val);
	else
		$qs = sprintf($qs, wrap_id($cfg[$route]['fallback_id_table'], $val));
	return $path.$qs;
}

/**
 * resolve route from wrap_setting('path_website_fallback') when not found on current site
 *
 * @return string|null|false same as wrap_path()
 */
function wrap_path_website_fallback($route, $value, $settings) {
	if (!wrap_setting('path_website_fallback')) return NULL;
	if (wrap_setting('path_website_fallback') === wrap_setting('site')) return NULL;
	if (!empty($settings['path_website_fallback'])) return NULL;

	$settings['path_website_fallback'] = true;
	$settings['hide_missing'] = true;
	return wrap_path_website(wrap_setting('path_website_fallback'), $route, $value, $settings);
}

/**
 * replace URL placeholders in path (e. g. %year%) with %s
 *
 * @param string $path
 * @param string $char whith what to replace
 * @return string
 */
function wrap_path_placeholder($path, $char = '%s') {
	if (!wrap_setting('url_placeholders')) return $path;
	foreach (array_keys(wrap_setting('url_placeholders')) as $placeholder) {
		$placeholder = sprintf($char === '*' ? '/%%%s%%' : '%%%s%%', $placeholder);
		if (!strstr($path, $placeholder)) continue;
		$path = str_replace($placeholder, $char, $path);
	}
	// remove duplicate *
	while (strstr($path, $char.'/'.$char))
		$path = str_replace($char.'/'.$char, $char, $path);
	while (strstr($path, $char.$char))
		$path = str_replace($char.$char, $char, $path);
	return $path;
}

/**
 * caller info for wrap_path() deprecation messages
 *
 * @return string e.g. " (called from path/to/file.inc.php:42 in function_name)"
 */
function _wrap_path_deprecation_caller() {
	$trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
	// [0] = _wrap_path_deprecation_caller, [1] = wrap_path, [2] = caller
	if (empty($trace[2])) return '';
	$t = $trace[2];
	$file = isset($t['file']) ? basename($t['file']) : '';
	$line = $t['line'] ?? 0;
	$func = isset($t['function']) ? $t['function'] : '';
	if ($file && $line)
		return sprintf(' (called from %s:%d%s)', $file, $line, $func ? ' in '.$func : '');
	return '';
}

function wrap_menu_hierarchy($route, $paths = [], $setting_key = '') {
	wrap_error(__FUNCTION__.' is deprecated, use wrap_routes_page_ids() instead', E_USER_DEPRECATED);
	return wrap_routes_page_ids($route, $paths, $setting_key);
}

/**
 * get additional page IDs for menu hierarchy
 *
 * @param string $route
 * @param array $paths (optional)
 * @param string $setting_key (optional, defaults to category=)
 * @return array
 * @todo refactor to merge code blocks with other wrap_routes_-functions
 * @todo do not save result as setting, but in a file similar as routes.json
 */
function wrap_routes_page_ids($route, $paths = [], $setting_key = '') {
	if (!$paths) return [];
	$paths = wrap_routes_page_ids_paths($paths);
	if (!$paths) return [];
	sort($paths);
	$setting = sprintf('%s_page_id[%s]', $route, implode(';', $paths));
	if ($id = wrap_setting($setting)) {
		if (is_array($id)) return $id;
		else return [$id];
	}
	
	// get brick from routes
	$cfg = wrap_cfg_files('routes');
	if (empty($cfg[$route]['brick'])) return [];
	$block = $cfg[$route]['brick'];
	
	// get all matching pages
	$sql = 'SELECT page_id, content
		FROM /*_PREFIX_*/webpages
		WHERE content LIKE "%%\%%\%%\%% %s %%"';
	$sql = sprintf($sql, $block);
	$pages = wrap_db_fetch($sql, 'page_id');
	if (!$pages) return wrap_setting($setting, []);

	// prepare blocks for comparison
	if ($setting_key)
		foreach ($paths as $index => $path)
			$paths[$index] = sprintf('%s=%s', $setting_key, $path);
	$block = sprintf('%s %s', $block, implode(' ', $paths));

	$page_ids = [];
	foreach ($pages as $page) {
		preg_match_all('/%%%(.+?)%%%/', $page['content'], $matches);
		if (empty($matches[1])) continue;
		foreach ($matches[1] as $match_block) {
			$match = brick_blocks_match($block, $match_block);
			if (!$match) continue;
			$page_ids[] = $page['page_id'];
		}
	}
	wrap_setting_write($setting, sprintf('[%s]', implode(',', $page_ids)));
	return $page_ids;
}

/**
 * drop empty menu-hierarchy paths so they are not used as a setting key
 *
 * @param array $paths
 * @return array
 */
function wrap_routes_page_ids_paths($paths) {
	$kept = [];
	foreach ($paths as $path) {
		if (!is_string($path)) continue;
		$path = trim($path);
		if ($path === '') continue;
		$kept[] = $path;
	}
	return $kept;
}

/**
 * menu items from routes with a menu group
 *
 * @param string $menu website, content, or module
 * @return array list of items with path, title, description, priority, key
 */
function wrap_routes_menu($menu) {
	$routes_cfg = wrap_cfg_files('routes');
	if (!$routes_cfg) return [];

	$items = [];
	foreach ($routes_cfg as $key => $route) {
		if (empty($route['menu'])) continue;
		if (empty($route['menu_title'])) continue;
		if ($route['menu'] !== $menu) continue;

		$path = wrap_path($key, [], ['hide_missing' => true]);
		if (!$path) continue;

		$items[] = [
			'path' => $path,
			'title' => $route['menu_title'],
			'description' => $route['menu_description'] ?? '',
			'priority' => array_key_exists('menu_priority', $route)
				? (int) $route['menu_priority']
				: null,
			'key' => $key,
		];
	}
	return $items;
}
