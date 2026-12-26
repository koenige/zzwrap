<?php 

/**
 * zzwrap
 * Formatting functions for strings and other data
 *
 * Part of »Zugzwang Project«
 * https://www.zugzwang.org/modules/zzwrap
 *
 *	wrap_convert_string()
 *	wrap_type_convert()
 *	wrap_numeric()
 *	wrap_mailto()
 *	wrap_date()
 *		_wrap_date_format()
 *	wrap_weekday()
 *	wrap_weekday_long()
 *	wrap_date_weekday()
 *	wrap_date_weekday_long()
 *	wrap_print()
 *  wrap_number()
 *  wrap_money()
 *		_wrap_money_currency_text()
 *  wrap_currency()
 *		_wrap_money_currency()
 *  wrap_html_escape()
 *  wrap_html_escape_text()
 *	_wrap_unit_format()
 *		wrap_bytes()
 *		wrap_gram()
 *		wrap_meters()
 *	wrap_bearing()
 *	wrap_altitude()
 *	wrap_calc()
 *
 * @author Gustaf Mossakowski <gustaf@koenige.org>
 * @copyright Copyright © 2007-2026 Gustaf Mossakowski
 * @license http://opensource.org/licenses/lgpl-3.0.html LGPL-3.0
 */


/**
 * convert a string into a different character encoding if necessary
 *
 * @param mixed $data
 * @param string $encoding (optional, if not set, internal encoding is used)
 * @return mixed
 */
function wrap_convert_string($data, $encoding = false) {
	if (!$encoding) $encoding = mb_internal_encoding();
	$detected_encoding = wrap_detect_encoding($data);
	if ($detected_encoding === $encoding) return $data;
	if (substr($detected_encoding, 0, 9) === 'ISO-8859-' AND 
		substr($encoding, 0, 9) === 'ISO-8859-') {
		// all ISO character encodings will be seen as ISO-8859-1
		// @see http://www.php.net/manual/en/function.mb-detect-order.php
		return $data;
	}
	if (!is_array($data)) {
		if ($detected_encoding === 'UTF-8') {
			if (substr($data, 0, 3) === "\xEF\xBB\xBF") { // UTF8_BOM
				$data = substr($data, 3);
			}
		}
		$data = mb_convert_encoding($data, $encoding, $detected_encoding);
	} else {
		if ($detected_encoding === 'UTF-8') {
			reset($data);
			$first = key($data);
			if (substr($data[$first], 0, 3) === "\xEF\xBB\xBF") { // UTF8_BOM
				$data[$first] = substr($data[$first], 3);
			}
		}
		foreach ($data as $index => $line) {
			$data[$index] = mb_convert_encoding($line, $encoding, $detected_encoding);
		}
	}
	return $data;
}

/**
 * detect character encoding
 *
 * @param mixed $data
 * @return string
 */
function wrap_detect_encoding($data) {
	if (is_array($data)) {
		// just support for one dimensional arrays
		$test_string = implode('', $data);
	} else {
		$test_string = $data;
	}
	if (substr($test_string, -1) === chr(241)) {
		$test_string .= 'a'; // PHP bug? Latin1 string ending with n tilde returns UTF-8
	}
	// strict mode (last parameter) set to true because function is probably
	// useless without (see http://php.net/mb_detect_encoding)
	$encoding = mb_detect_encoding($test_string, mb_detect_order(), true);
	// html_entity_decode() and htmlspecialchars() do not work with ASCII
	if ($encoding === 'ASCII') return 'ISO-8859-1';
	return $encoding;
}

/**
 * convert string to scalar type (int, float or string)
 *
 * @param string|int|float $value Value to convert (will be cast to string first)
 * @param string $type 'string', 'int', 'float', 'auto' or 'numeric'
 *		'auto': int if value looks like integer, float if numeric, else string
 *		'numeric': int or float if value is numeric, else null
 * @return string|int|float|null
 */
function wrap_type_convert($value, $type = 'string') {
	$value = (string) $value;
	switch ($type) {
	case 'int':
		return (int) $value;
	case 'float':
		return (float) $value;
	case 'auto':
		if (preg_match('/^-?\d+$/', $value)) return (int) $value;
		if (is_numeric($value)) return (float) $value;
		return $value;
	case 'numeric':
		return wrap_numeric($value);
	case 'string':
	default:
		return $value;
	}
}

/**
 * Parse one number using locale decimal and thousands separators (settings).
 *
 * Strips ASCII spaces and non-breaking spaces; removes thousands_separator;
 * maps decimal_point to '.'; rejects scientific notation and multiple decimals.
 *
 * @param string $value
 * @return int|float|null Null if not a valid number string
 */
function wrap_numeric($value) {
	$value = trim((string) $value);
	if ($value === '') return null;

	// replace spaces, non-breaking spaces
	if (wrap_setting('character_set') === 'utf-8')
		$value = str_replace(chr(194) . chr(160), '', $value);
	else
		$value = str_replace(chr(160), '', $value);
	$value = str_replace(' ', '', $value);

	// check for locale settings
	if (wrap_setting('thousands_separator'))
		$value = str_replace(wrap_setting('thousands_separator'), '', $value);
	if (wrap_setting('decimal_point') AND wrap_setting('decimal_point') !== '.') {
		if (substr_count($value, wrap_setting('decimal_point')) > 1) return null;
		$value = str_replace(wrap_setting('decimal_point'), '.', $value);
	}
	
	// check for invalid characters
	if (substr_count($value, '.') > 1) return null;
	if (!preg_match('/^[+-]?\d+(\.\d+)?$/', $value)) return null;

	// valid values
	if (preg_match('/^[+-]?\d+$/', $value)) return (int) $value;
	if (preg_match('/^[+-]?\d+\.0+$/', $value)) return (int) (float) $value;
	return (float) $value;
}

/**
 * set internal character encoding for mulitbyte functions
 *
 * @param string $character_encoding (setting 'character_set')
 * @return bool
 */
function wrap_set_encoding($character_encoding) {
	// note: mb_-functions obiously cannot tell Latin1 from other Latin encodings!
	$iso = str_starts_with($character_encoding, 'iso-8859-') ? strtoupper($character_encoding) : 'ISO-8859-1';
	mb_detect_order(['ASCII', 'UTF-8', $iso]);
	switch ($character_encoding) {
	case 'utf-8':
		mb_internal_encoding('UTF-8');
		break;
	case 'iso-8859-1':
		mb_internal_encoding('ISO-8859-1');
		break;
	case 'iso-8859-2':
		mb_internal_encoding('ISO-8859-2');
		break;
	}
	return true;
}

/**
 * convert array to different encoding
 *
 * @param array $data
 * @param string $encoding
 * @return array
 */
function wrap_convert_encoding($data, $encoding) {
	foreach ($data as $key => &$value) {
		if (is_array($value))
			$value = wrap_convert_encoding($value, $encoding);
		else
			$value = mb_convert_encoding($value, 'UTF-8');
	}
	return $data;
}

/**
 * convert a string to a filename (just ASCII characters)
 *
 * @param string $str input string
 * @param string $spaceChar character to use for spaces
 * @param array $replacements
 * @return string
 */
function wrap_filename($str, $spaceChar = '-', $replacements = []) {
	static $characters = [];
	if (!$characters)
		$characters = wrap_tsv_parse('transliteration-characters');
	
	if (is_array($str)) {
		wrap_error([
			'wrap_filename() only accepts strings.', ['data' => $str]
		]);
		$str = 'unknown';
	}
	$str = wrap_convert_string($str, 'UTF-8');
	wrap_set_encoding('utf-8');
	$str = trim($str);

	// get rid of html entities
	$str = html_entity_decode($str);
	if (strstr($str, '&#')) {
		if (strstr($str, '&#x')) {
			$str = preg_replace('~&#x([0-9a-f]+);~i', '', $str);
		}
		$str = preg_replace('~&#([0-9]+);~', '', $str);
	}

	$_str = '';
	$i_max = mb_strlen($str);
	for ($i = 0; $i < $i_max; $i++) {
		$ch = mb_substr($str, $i, 1);
		if (in_array($ch, array_keys($replacements))) {
			$_str .= $replacements[$ch];
			continue;
		}
		if (array_key_exists(strval($ch), $characters)) {
			$_str .= $characters[$ch];
		} elseif ($ch === ' ') {
			$_str .= $spaceChar;
		} elseif (preg_match('/[A-Za-z0-9]/u', $ch)) {
			$_str .= $ch;
		} else {
			continue;
		}
	}

	$_str = str_replace("{$spaceChar}{$spaceChar}", "{$spaceChar}",	$_str);
	$_str = str_replace("{$spaceChar}-", '-',	$_str);
	$_str = str_replace("-{$spaceChar}", '-',	$_str);
	$_str = rtrim($_str, $spaceChar);
	// require at least one character
	if (!$_str) $_str = wrap_setting('format_filename_empty') ?? $spaceChar;

	wrap_set_encoding(wrap_setting('character_set'));
	return $_str;
}

/**
 * Format an e-mail link, nice way with name encoded
 * small protection against spammers
 *
 * @param string $person name of the person
 * @param string $mail e-mail address
 * @param string $attributes (optional attributes for the anchor)
 * @param bool $href_only if true, return obfuscated href value only (for href="…")
 * @return string HTML anchor with mailto-Link, or href value if $href_only
 */
function wrap_mailto($person, $mail, $attributes = false, $href_only = false) {
	if (!$mail) return '';
	$encoded = str_replace('@', '&#64;', urlencode($person ? '<'.$mail.'>' : $mail));
	$href = '&#109;&#x61;&#105;&#x6c;t&#111;&#x3a;'
		.($person ? '%22'.str_replace(' ', '%20', $person).'%22%20' : '')
		.$encoded;
	if ($href_only) return $href;
	return '<a href="'.$href.'"'.$attributes.'>'.str_replace('@', '&#64;', $mail).'</a>';
}

/**
 * Format an e-mail link, without name
 *
 * @param string $mail
 * @return string
 */
function wrap_mail_format($mail) {
	return wrap_mailto('', $mail);
}

/**
 * Format a date
 *
 * @param string $date
 *		date in ISO format, e. g. "2004-03-12" or period "2004-03-12/2004-03-20"
 *		other date set in first part of format
 * @param string $format format which should be used; if omitted, from setting
 *		date_format, defaults to `dates`; locale from setting lang if not part
 *		of format (e. g. `dates`, `dates-weekday`):
 *		dates: 12.03.2004, 12.-14.03.2004, 12.04.-13.05.2004, 
 *			31.12.2004-06.01.2005
 *		dates-plain: same as dates but without HTML wrapper
 *		rfc1123->datetime,
 *		rfc1123->timestamp,
 *		timestamp->rfc1123
 *		timestamp->datetime
 * @return string
 */
function wrap_date($date, $format = false) {
	if (!$date) return '';
	if (!$format) $format = wrap_setting('date_format');
	
	if (strstr($format, '->')) {
		// reformat all inputs to timestamps
		$format = explode('->', $format);
		$input_format = $format[0];
		$output_format = $format[1];
	} else {
		$input_format = 'iso8601';
		$output_format = $format;
	}

	switch ($input_format) {
	case 'iso8601':
		if (strstr($date, '/')) {
			$dates = explode('/', $date);
		} else {
			$dates = [$date];
		}
		foreach ($dates as $index => $mydate) {
			if (!$mydate) continue;
			if (preg_match("/^([0-9]{4}-[0-9]{2}-[0-9]{2}) [0-2][0-9]:[0-5][0-9]:[0-5][0-9]$/", $mydate, $match)) {
				// DATETIME YYYY-MM-DD HH:ii:ss
				$dates[$index] = $match[1]; // ignore time, it's a date function
			} elseif (!preg_match("/^[0-9]{1,4}-[0-9]{2}-[0-9]{2}$/", $mydate)) {
				wrap_error(['Date %s is currently either not supported as ISO date or no ISO date at all.', ['values' => [$date]]]);
				return $date;
			}
		}
		$begin = $dates[0];
		$end = (!empty($dates[1]) AND $dates[1] !== $begin) ? $dates[1] : '';
		break;
	case 'rfc1123':
		// input = Sun, 06 Nov 1994 08:49:37 GMT
		$time = strtotime($date);
		// @todo: what happens with dates outside the timestamp scope?
		break;
	case 'timestamp':
		// input = 784108177
		$time = $date;
		break;
	default:
		wrap_error(['Unknown input format %s', ['values' => [$input_format]]]);
		break;
	}

	if ($output_format === 'dates') {
		$formats = [];
	} elseif (str_starts_with($output_format, 'dates-')) {
		$formats = explode('-', substr($output_format, 6));
		$output_format = 'dates';
	}

	switch ($output_format) {
	case 'dates':
		$plain = in_array('plain', $formats);
		if ($plain) $formats = array_diff($formats, ['plain']);
		return _wrap_date_out(_wrap_dates($begin, $end, $formats), $plain);
	case 'datetime':
		// output 1994-11-06 08:49:37
		return date('Y-m-d H:i:s', $time);
	case 'timestamp':
		// output = 784108177
		return $time;
	case 'rfc1123':
		// output Sun, 06 Nov 1994 08:49:37 GMT
		return gmdate('D, d M Y H:i:s', $time). ' GMT';
	}
	wrap_error(['Unknown output format %s', ['values' => [$output_format]]]);
	return '';
}

/**
 * format a date
 * always return plain text, no HTML
 *
 * @param string $date
 * @return string
 */
function wrap_date_plain($date) {
	$format = explode('-', wrap_setting('date_format'));
	if (!in_array('plain', $format)) $format[] = 'plain';
	return wrap_date($date, implode('-', $format));
}

/**
 * output of a date, formatted for humans
 *
 * @param string $begin
 * @param string $end
 * @param string $formats
 * @return string
 */
function _wrap_dates($begin, $end, $formats) {
	// language = everything before the first known modifier
	// no language in format? use setting lang
	$modifiers = ['plain', 'weekday', 'long', 'short', 'no_month', 'no_year'];
	$lang = [];
	while ($formats AND !in_array($formats[0], $modifiers, true))
		$lang[] = array_shift($formats);
	$lang = $lang ? implode('-', $lang) : wrap_setting('lang');

	$set['p'] = ['lang' => $lang];
	$set['months_long'] = wrap_months($lang) ?? [];

	// most specific languages first (e. g. a future en-US before en)
	switch (true) {
		case wrap_lang_match($lang, 'de'):
			$set['sep'] = '.'; $set['order'] = 'DMY';
			$set['months_if_no_day'] = $set['months_long'];
			if (in_array('long', $formats)) $set['sep'] = ['. ', ' '];
			break; // dd.mm.yyyy
		case wrap_lang_match($lang, 'nl'):
			$set['sep'] = '-'; $set['order'] = 'DMY';
			break; // dd-mm-yyyy
		case wrap_lang_match($lang, 'en'):
			$set['sep'] = ' '; $set['order'] = 'DMY';
			$set['months'] = wrap_months_short($lang) ?? [];
			break; // dd/mm/yyyy
		case wrap_lang_match($lang, 'pl'):
			$set['sep'] = '.'; $set['order'] = 'DMY';
			$set['months_if_no_day'] = $set['months_long'];
			if (in_array('long', $formats)) $set['sep'] = ['. ', ' '];
			break;
		default:
			wrap_error(['Language %s currently not supported', ['values' => [$lang]]]);
			$set['order'] = 'YMD';
			$set['sep'] = ' ';
			break;
	}

	if (!empty($set['sep'])) {
		if (!is_array($set['sep']) OR count($set['sep']) !== 2) {
			$set['sep'][0] = $set['sep'][1] = $set['sep'];
		}
	}

	if (!$end) {
		// 12.03.2004 or 03.2004 or 2004
		return [
			_wrap_date_format($begin, $set, $formats)
		];
	} elseif (substr($begin, 7) === substr($end, 7)
		AND substr($begin, 0, 4) === substr($end, 0, 4)
		AND substr($begin, 7) === '-00'
		AND substr($begin, 4) !== '-00-00') {
		// 2004-03-00 2004-04-00 = 03-04.2004
		return [
			_wrap_date_format('0000'.substr($begin, 4), $set, $formats),
			_wrap_date_format($end, $set, $formats)
		];
	} elseif (substr($begin, 0, 7) === substr($end, 0, 7)
		AND substr($begin, 7) !== '-00') {
		// 12.-14.03.2004 -- trim to remove space if '. ' is separator
		return [
			_wrap_date_format($begin, $set, array_merge($formats, ['no_month'])),
			_wrap_date_format($end, $set, $formats)
		];
	} elseif (substr($begin, 0, 4) === substr($end, 0, 4)
		AND substr($begin, 7) !== '-00') {
		// 12.04.-13.05.2004
		return [
			_wrap_date_format($begin, $set, array_merge($formats, ['no_year'])),
			_wrap_date_format($end, $set, $formats)
		];
	} else {
		// 2004-03-00 2005-04-00 = 03.2004-04.2005
		// 2004-00-00 2005-00-00 = 2004-2005
		// 31.12.2004-06.01.2005
		return [
			_wrap_date_format($begin, $set, $formats),
			_wrap_date_format($end, $set, $formats)
		];
	}
}

/**
 * create HTML output of date(s), put a divis inbetween
 *
 * @param array $dates
 * @param bool $plain (optional) if true, output plain text without HTML
 * @return string
 */
function _wrap_date_out($dates, $plain = false) {
	// decode HTML entities as this function can be used for mails as well
	$bis = $plain ? ' – ' : html_entity_decode('</span>&#8239;–&#8239;<span class="date">');
	$output = implode($bis, $dates);
	if ($plain) return $output;
	$output = sprintf('<span class="date">%s</span>', $output);
	return $output;
}

/**
 * reformats an ISO 8601 date
 * 
 * @param string $date e. g. 2004-05-31
 * @param array $set settings:
 * 	array 'sep' separator
 * 	string 'order' 'DMY', 'YMD', 'MDY'
 *  array 'months'
 * @param array $formats 'long', 'short', 'noyear', 'weekday'
 * @return string
 */
function _wrap_date_format($date, $set, $formats = []) {
	if (!$date) return '';
	list($year, $month, $day) = explode('-', $date);

	if (in_array('long', $formats) && $day !== '00')
		$day = (string) (int) $day;

	while (substr($year, 0, 1) === '0') {
		// 0800 = 800 etc.
		$year = substr($year, 1);
	}
	if (in_array('short', $formats))
		$year = substr($year, -2);
	elseif (in_array('no_year', $formats) OR in_array('no_month', $formats))
		$year = '';

	if ($day === '00' AND $month === '00') {
		return $year;
	}

	if (in_array('no_month', $formats)) {
		$month = '';
		$set['order'] = 'D';
	} elseif (in_array('long', $formats) AND !empty($set['months_long'])) {
		$month = $set['months_long'][intval($month)];
	} else {
		if (!empty($set['months'])) {
			$month = $set['months'][intval($month)];
		}
		if ($day === '00' AND !empty($set['months_if_no_day'])) {
			return $set['months_if_no_day'][intval($month)].' '.$year;
		}
	}
	switch ($set['order']) {
	case 'DMY':
		if ($set['sep'][0] === '.' AND $set['sep'][1] === '.') {
			// let date without year end with dot
			$output = ($day === '00' ? '' : $day.$set['sep'][0]).$month.$set['sep'][1].$year;
		} else {
			$output = ($day === '00' ? '' : $day.$set['sep'][0]).$month.($year !== '' ? $set['sep'][1].$year : '');
		}
		break;
	case 'YMD':
		$output = ($year !== '' ? $year.$set['sep'][0] : '').$month.($day === '00' ? '' : $set['sep'][1].$day);
		break;
	case 'MDY':
		$output = $month.($day === '00' ? '' : $set['sep'][0].$day).($year !== '' ? $set['sep'][1].$year : '');
		break;
	case 'D':
		$output = ($day === '00' ? '' : $day).$set['sep'][0];
		break;
	}

	// Add weekday if requested
	if (in_array('weekday', $formats) && $day !== '00' && $month !== '00') {
		$weekday = wrap_weekday($date, $set['p']['lang'] ?? null);
		if ($weekday && $weekday !== $date)
			$output = sprintf('<span class="weekday">%s</span> %s', $weekday, $output);
	}
	return $output;
}

/**
 * format a date/time period
 *
 * show weekdays, show short form of month, do not repeat month/year for start date
 * do not show seconds
 *
 * @param string $period
 * @return string
 */
function wrap_period($period) {
	$dates = explode('/', $period);
	foreach ($dates as $index => $part_date) {
		$part_date = explode('T', $part_date);
		$date[$index] = $part_date[0] ?? NULL;
		$time[$index] = $part_date[1] ?? NULL;
		if (!$time[$index] and strstr($date[$index], ':')) {
			$time[$index] = $date[$index];
			$date[$index] = NULL;
		}
	}
	
	$format = [
		wrap_setting('lang'), 'weekday'
	];

	if (count($date) === 1) {
		if (!$date[0]) return _wrap_period_time($time[0]);
		if (!$time[0]) return _wrap_date_out(_wrap_dates($date[0], NULL, $format));
		return _wrap_dates($date[0], NULL, $format).' '._wrap_period_time($time[0]);
	}
	if (!$date[0] AND !$date[1])
		return _wrap_period_times($time[0], $time[1]);
	if (!$time[0] AND !$time[1])
		return _wrap_date_out(_wrap_dates($date[0], $date[1], $format));
	
	if ($date[0] === $date[1])
		return _wrap_date_out(_wrap_dates($date[0], NULL, $format)).' '
			._wrap_period_times($time[0], $time[1]);
	
	$dates = _wrap_dates($date[0], $date[1], $format);
	if ($time[0])
		$dates[0] .= ' '._wrap_period_time($time[0]);
	if ($time[1])
		$dates[1] .= ' '._wrap_period_time($time[1]);
	return _wrap_date_out($dates);
}

/**
 * format time begin
 *
 * @param string $time
 * @return string
 */
function _wrap_period_time($time) {
	$time = _wrap_period_time_format($time);
	return wrap_text('%s&nbsp;h', ['values' => [$time], 'context' => 'time']);
}

/**
 * format time begin/time end (or just time end)
 *
 * @param string $time_begin
 * @param string $time_end
 * @return string
 */
function _wrap_period_times($time_begin, $time_end) {
	$time_begin = _wrap_period_time_format($time_begin);
	$time_end = _wrap_period_time_format($time_end);
	$text = wrap_text('%s–%s&nbsp;h', ['values' => [$time_begin, $time_end], 'context' => 'time']);
	$text = str_replace('–', '<wbr>–', $text);
	return $text;
}

/**
 * format a time string
 * reduce to the minimal string needed
 *
 * @param string $time
 * @return string
 */
function _wrap_period_time_format($time) {
	if (!$time) return $time;
	if (str_starts_with($time, 'T')) $time = substr($time, 1);
	if (!strpos($time, ':')) return $time;
	$time = explode(':', $time);
	if ($time[1] === '00') return $time[0];
	return wrap_text('%s:%s', ['values' => [$time[0], $time[1]], 'context' => 'time']);
}

/**
 * return weekday abbreviation for an ISO date (YYYY-MM-DD)
 *
 * @param string $date
 * @param string $lang (optional, uses setting 'lang' as default)
 * @return string
 */
function wrap_weekday($date, $lang = null) {
	if (!$date) return '';
	$day = _wrap_weekday_day($date);
	if (!$day) return $date;
	$weekdays = wrap_weekdays_short($lang);
	if ($weekdays === null) return $date;
	return $weekdays[$day] ?? $date;
}

/**
 * return full weekday name for an ISO date (YYYY-MM-DD)
 *
 * @param string $date
 * @param string $lang (optional, uses setting 'lang' as default)
 * @return string
 */
function wrap_weekday_long($date, $lang = null) {
	if (!$date) return '';
	$day = _wrap_weekday_day($date);
	if (!$day) return $date;
	$weekdays = wrap_weekdays($lang);
	if ($weekdays === null) return $date;
	return $weekdays[$day] ?? $date;
}

/**
 * weekday abbreviation and formatted date (ISO date in)
 *
 * @param string $date
 * @param string $lang (optional, uses setting 'lang' as default)
 * @return string
 */
function wrap_date_weekday($date, $lang = null) {
	if (!$date) return '';
	return wrap_weekday($date, $lang).' '.wrap_date($date);
}

/**
 * full weekday name and formatted date (ISO date in)
 *
 * @param string $date
 * @param string $lang (optional, uses setting 'lang' as default)
 * @return string
 */
function wrap_date_weekday_long($date, $lang = null) {
	if (!$date) return '';
	return wrap_weekday_long($date, $lang).', '.wrap_date($date);
}

function _wrap_weekday_day($date) {
	try {
		return intval((new DateTime($date))->format('N'));
	} catch (Exception $e) {
		return null;
	}
}

/**
 * debug: interactive array debugger with expandable levels
 * Shows top-level keys/values first, allows clicking to expand nested levels
 *
 * @param array $array
 * @param string $color (optional)
 * @param bool $html (optional)
 * @param int|null $max_string_length max UTF-8 characters per string (0 = no limit; null = setting)
 * @return string
 */
function wrap_print($array, $color = 'FFF', $html = true, $max_string_length = null) {
	static $calls = 0;
	if ($max_string_length === null)
		$max_string_length = wrap_setting('format_print_max_string_length');
	if (!$html)
		return sprintf('<pre>%s</pre>', wrap_print_simple($array));
	if (!function_exists('brick_format'))
		return sprintf('<pre>%s</pre>', wrap_print_simple($array));
	
	$data = [
		'color' => $color
	];
	
	if (!is_array($array)) {
		$data['simple'] = true;
		$data['content'] = wrap_print_simple($array);
		if ($max_string_length && is_string($array)
			&& mb_strlen($array, 'UTF-8') > $max_string_length) {
			$data['content'] = mb_substr($data['content'], 0, $max_string_length, 'UTF-8')
				.sprintf("\n… (%d characters total, truncated)", mb_strlen($array, 'UTF-8'));
		}
		$data['content'] = htmlspecialchars($data['content'], ENT_QUOTES, 'UTF-8');
		return wrap_template('debug-print', $data);
	}
	
	// Generate unique ID for this debug output
	$data['count'] = count($array);
	list($data['array'], $data['expand']) = _wrap_print_level($array, $max_string_length);
	$data['include_print_js'] = $calls ? false : true;
	if (!$data['expand']) $data['expand'] = NULL;
	else $calls++;
	return wrap_template('debug-print', $data);
}

function wrap_print_simple($array) {
	ob_start();
	print_r($array);
	return ob_get_clean();
}

/**
 * Recursively render array levels for the interactive debugger
 *
 * @param array $array
 * @param int $max_string_length 0 = no strict limit on string display
 * @param array $processed
 * @param int $level
 * @return array
 */
function _wrap_print_level($array, $max_string_length, $processed = [], $level = 0) {
	$data = [];
	$index = 0;

	foreach ($array as $key => $value) {
		$data[$index]['level'] = $level + 1;
		$data[$index]['key_is_string'] = is_string($key);
		$data[$index]['key'] = is_string($key) ? htmlspecialchars($key, ENT_QUOTES, 'UTF-8') : $key;
		if ((is_array($value) OR is_object($value)) && !empty($value)) {
			$content_id = _wrap_print_content_id($value);
			if (in_array($content_id, $processed)) {
				$data[$index]['type'] = 'recursion';
			} else {
				// Array value - make it expandable
				$data[$index]['item_count'] = count($value);
				$next_processed = $processed;
				$next_processed[] = $content_id;
				list($data[$index]['array'], $expand) = _wrap_print_level($value, $max_string_length, $next_processed, $level + 1);
			}
		} else {
			// Simple value - show directly
			if (is_null($value)) {
				$data[$index]['type'] = 'null';
			} elseif (is_bool($value)) {
				$data[$index]['type'] = 'bool';
				$data[$index]['value'] = $value;
			} elseif (is_numeric($value)) {
				$data[$index]['type'] = 'numeric';
				$data[$index]['value'] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
			} elseif (is_string($value)) {
				$data[$index]['type'] = 'string';
				if ($max_string_length > 0 && mb_strlen($value, 'UTF-8') > $max_string_length) {
					$data[$index]['truncated'] = true;
					$data[$index]['full_length'] = mb_strlen($value, 'UTF-8');
					$data[$index]['value'] = htmlspecialchars(
						mb_substr($value, 0, $max_string_length, 'UTF-8'),
						ENT_QUOTES,
						'UTF-8'
					);
				} else {
					$data[$index]['value'] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
				}
			} else {
				$data[$index]['type'] = 'other';
				$data[$index]['value'] = ucfirst(htmlspecialchars(gettype($value), ENT_QUOTES, 'UTF-8'));
			}
		}
		
		$index++;
	}
	return [wrap_template('debug-print-detail', $data), $expand ?? $level];
}

/**
 * Fingerprint for recursion detection without serializing huge arrays
 *
 * @param array|object $value
 * @return string
 */
function _wrap_print_content_id($value) {
	if (is_object($value)) {
		return spl_object_hash($value);
	}
	if (_wrap_print_estimated_bytes($value) > 65536) {
		$keyrepr = implode("\0", array_map('strval', array_keys($value)));
		return 'array_' . md5($keyrepr . "\0" . count($value));
	}
	return 'array_' . md5(serialize($value));
}

/**
 * Rough byte sum of strings in a structure (caps early for wrap_print fingerprints)
 *
 * @param mixed $value
 * @param int $depth
 * @return int
 */
function _wrap_print_estimated_bytes($value, $depth = 0) {
	if ($depth > 24) return 0;
	if (is_string($value)) {
		$n = strlen($value);
		return $n > 65536 ? 65537 : $n;
	}
	if (is_array($value)) {
		$sum = 0;
		foreach ($value as $v) {
			$sum += _wrap_print_estimated_bytes($v, $depth + 1);
			if ($sum > 65536) return $sum;
		}
		return $sum;
	}
	return 64;
}

/**
 * Format a number
 *
 * @param string $number
 * @param string $format format which should be used:
 *		roman->arabic
 *		arabic->roman
 *		simple (default)
 * @return string
 */
function wrap_number($number, $format = false) {
	if (!$number AND $number !== '0' AND $number !== 0) return '';

	if (!$format) $format = wrap_setting('number_format');
	
	switch ($format) {
	case 'roman->arabic':
	case 'arabic->roman':
		$roman_letters = [
			1000 => 'M', 900 => 'CM', 500 => 'D', 400 => 'CD', 100 => 'C',
			90 => 'XC', 50 => 'L', 40 => 'XL', 10 => 'X', 9 => 'IX', 5 => 'V', 
			4 => 'IV', 1 => 'I'
		];
		if (is_numeric($number)) {
			// arabic/roman
			if ($number > 3999 OR $number < 1) {
				wrap_error([
					'Sorry, we can only convert numbers between 1 and 3999 to roman numbers.'
				], E_USER_NOTICE);
				return '';
			}
			$output = '';
			foreach ($roman_letters as $arabic => $letter) {
				while ($number >= $arabic) {
					$output .= $letter;
					$number -= $arabic;
				}
			}
		} else {
			// roman/arabic
			$output = 0;
			$input = $number;
			$error = false;
			foreach ($roman_letters as $value => $key) {
				$count = 0;
				while (strpos($number, $key) === 0) {
					$output += $value;
					$number = substr($number, strlen($key));
					$count++;
				}
				// validity check: combined letters and letters representing
				// half of 10^n might be repeated once; other letters four times
				if (strlen($key) === 2 AND $count > 1) $error = true;
				elseif (substr($value, 0, 1) == '5' AND $count > 1) $error = true;
				elseif ($count > 4) $error = true;
			}
			// if it's a valid number, no character may remain
			if ($number) $error = true;
			if ($error) {
				wrap_error([
					'Sorry, <strong>%s</strong> appears not to be a valid roman number.'
				, ['values' => wrap_html_escape($input)]], E_USER_NOTICE);
				return '';
			}
		}
		return $output;
	case 'two-decimal-places':
		$output = number_format($number, 2, wrap_setting('decimal_point'), wrap_setting('thousands_separator'));
		return $output;
	case 'simple':
	case 'simple-hidezero':
		if (strstr($number, '.')) {
			if ($format === 'simple-hidezero' AND (str_ends_with($number, '.0') OR str_ends_with($number, '.00') OR str_ends_with($number, '.000'))) {
				$output = number_format($number, 0, wrap_setting('decimal_point'), wrap_setting('thousands_separator'));
			} else {
				$output = number_format($number, 1, wrap_setting('decimal_point'), wrap_setting('thousands_separator'));
			}
		} else {
			$output = number_format($number, 0, wrap_setting('decimal_point'), wrap_setting('thousands_separator'));
		}
		return $output;
	default:
		wrap_error(['Sorry, the number format <strong>%s</strong> is not supported.',
			['values' => wrap_html_escape($format)]], E_USER_NOTICE);
		return '';
	}
}

/**
 * returns percentage with one decimal place
 *
 * @param double $number
 * @return string
 */
function wrap_percent($number) {
	$number *= 100;
	$number = number_format($number, 1, wrap_setting('decimal_point'), wrap_setting('thousands_separator'));
	$number .= html_entity_decode('&nbsp;%');
	return $number;
}

/**
 * Format a monetary amount
 *
 * Uses decimal_point and thousands_separator from settings (see wrap_set_units()).
 * Decimal places follow the ISO 4217 minor units of the currency, if known;
 * otherwise two decimal places are used.
 * The currency may be part of the value, as prepended or appended alphabetic
 * code ('EUR 4372.28', '446.44 USD'); it is shown again in the same position.
 *
 * @param string $number amount, optionally with ISO 4217 code prepended/appended
 * @param string $format one or more format tokens, also space-separated
 *		in a single string (optional):
 *		[A-Z]{3}: ISO 4217 alphabetic code, e.g. EUR
 *		short: show currency as alphabetic code with the name as title,
 *			e.g. <abbr title="Euro">EUR</abbr>
 *			(default if currency is part of the value)
 *		symbol: show currency as symbol via wrap_currency(),
 *			e.g. <abbr title="Euro (EUR)">€</abbr>
 *		long: show currency name, e.g. Euro
 *		prepended: show currency before the amount
 *		appended: show currency after the amount
 *			(default is the position in the value, or appended)
 *		plain: plain text for e-mail etc., no HTML markup
 * @return string
 */
function wrap_money($number, ...$format) {
	$currency = '';
	$style = '';
	$position = '';
	$plain = false;

	$tokens = [];
	foreach ($format as $part) {
		if (!$part) continue;
		$tokens = array_merge($tokens, explode(' ', $part));
	}
	foreach ($tokens as $token) {
		if (preg_match('/^[A-Z]{3}$/', $token)) {
			$currency = $token;
			continue;
		}
		if (in_array($token, ['prepended', 'appended'])) {
			$position = $token;
			continue;
		}
		if ($token === 'plain') {
			$plain = true;
			continue;
		}
		if (in_array($token, ['short', 'symbol', 'long'])) {
			$style = $token;
			continue;
		}
		wrap_error(['Sorry, the money format <strong>%s</strong> is not supported.',
			['values' => wrap_html_escape($token)]], E_USER_NOTICE);
	}
	// an explicit position means the currency should be shown
	if ($position AND !$style) $style = 'short';

	// currency code prepended or appended to the value?
	if (is_string($number)) {
		if (preg_match('/^([A-Z]{3})\s+(.+)$/', trim($number), $matches)) {
			$currency = $matches[1];
			if (!$position) $position = 'prepended';
			$number = $matches[2];
			if (!$style) $style = 'short';
		} elseif (preg_match('/^(.+)\s+([A-Z]{3})$/', trim($number), $matches)) {
			$currency = $matches[2];
			$number = $matches[1];
			if (!$style) $style = 'short';
		}
	}
	if (!is_numeric($number)) return $number;

	$currency_data = _wrap_money_currency($currency);
	$decimals = 2;
	if (is_numeric($currency_data['Minor unit'] ?? ''))
		$decimals = (int) $currency_data['Minor unit'];
	$text = number_format($number, $decimals, wrap_setting('decimal_point'), wrap_setting('thousands_separator'));

	if (!$currency OR !$style) return $text;
	$currency_text = _wrap_money_currency_text($currency, $style, $currency_data, $plain);
	$separator = "\xC2\xA0";
	if ($position === 'prepended')
		return $currency_text.$separator.$text;
	return $text.$separator.$currency_text;
}

/**
 * currency for display, as code, symbol or name
 *
 * @param string $currency ISO 4217 alphabetic code
 * @param string $style 'short', 'symbol' or 'long'
 * @param array $currency_data data from currencies.tsv
 * @param bool $plain plain text, no HTML
 * @return string
 */
function _wrap_money_currency_text($currency, $style, $currency_data, $plain = false) {
	if (!$currency_data) return $currency;
	switch ($style) {
	case 'symbol':
		if ($plain) return $currency_data['Symbol'] ?: $currency;
		return wrap_currency($currency);
	case 'long':
		return $currency_data['Currency'];
	default:
		if ($plain) return $currency;
		return sprintf('<abbr title="%s">%s</abbr>'
			, $currency_data['Currency'], $currency);
	}
}

/**
 * return a currency symbol for a currency
 *
 * @param string $currency
 * @return string
 * @todo some currencies have different symbols for singular and plural
 */
function wrap_currency($currency) {
	$currency_data = _wrap_money_currency($currency);
	if (!$currency_data) return $currency;
	$text = sprintf('<abbr title="%s (%s)">%s</abbr>'
		, $currency_data['Currency']
		, $currency_data['Alphabetic Code']
		, $currency_data['Symbol'] ?: $currency_data['Alphabetic Code']
	);
	return $text;
}

/**
 * get currency data from currencies.tsv
 *
 * @param string $currency ISO 4217 alphabetic code
 * @return array
 */
function _wrap_money_currency($currency) {
	if (!$currency) return [];
	static $currencies = [];
	if (!$currencies)
		$currencies = wrap_tsv_parse('currencies', 'default/custom');
	return $currencies[$currency] ?? [];
}

/**
 * Escapes unvalidated strings for HTML values (< > & " ')
 *
 * @param string $string
 * @return string
 */
function wrap_html_escape($string) {
	if (!$string) return $string;
	if (is_array($string)) {
		wrap_error([
			'wrap_html_escape() only handles strings', ['data' => $string]
		]);
		return '';
	}
	// overwrite default character set UTF-8 because htmlspecialchars will
	// return NULL if character set is unknown
	switch (wrap_setting('character_set')) {
		case 'iso-8859-2': $character_set = 'ISO-8859-1'; break;
		default: $character_set = wrap_setting('character_set'); break;
	}
	$new_string = @htmlspecialchars($string, ENT_QUOTES, $character_set);
	if (!$new_string) $new_string = htmlspecialchars($string, ENT_QUOTES, 'ISO-8859-1');
	return $new_string;
}

/**
 * Escapes unvalidated strings for HTML text nodes (< > & only)
 *
 * @param string $string
 * @return string
 */
function wrap_html_escape_text($string) {
	if (!$string) return $string;
	if (is_array($string)) {
		wrap_error([
			'wrap_html_escape_text() only handles strings', ['data' => $string]
		]);
		return '';
	}
	switch (wrap_setting('character_set')) {
		case 'iso-8859-2': $character_set = 'ISO-8859-1'; break;
		default: $character_set = wrap_setting('character_set'); break;
	}
	$flags = ENT_NOQUOTES | ENT_SUBSTITUTE;
	$new_string = @htmlspecialchars($string, $flags, $character_set);
	if (!$new_string) $new_string = htmlspecialchars($string, $flags, 'ISO-8859-1');
	return $new_string;
}

/**
 * Escapes strings for JavaScript, replaces new lines with \n plus other special
 * characters
 *
 * backslash, Horizontal Tabulator, Vertical Tabulator, Form Feed, New Line,
 * Carriage Return, Nul char are replaced, Backspace \b not supported,
 * @param string $string
 * @return string
 */
function wrap_js_escape($string) {
	$string = addcslashes($string, "\\\v\t\f\n\r\0'\"");
	return $string;
}

/**
 * Escapes strings for JavaScript, replaces new lines with <br>\n plus other 
 * special characters
 *
 * @param string $string
 * @return string
 */
function wrap_js_nl2br($string) {
	$string = nl2br($string, false);
	$string = wrap_js_escape($string);
	return $string;
}

/**
 * formats a numeric value into a readable representation using different units
 *
 * @param int $value value to format
 * @param int $precision
 * @param array $units units that can be used, indexed by power
 * @param int $factor factor between different units, defaults to 1000
 * @param int $precision
 * @return string
 */
function _wrap_unit_format($value, $precision, $units, $factor = 1000) {
	if (!is_numeric($value)) return $value;
	$value = max($value, 0);
	$pow = floor(($value ? log($value) : 0) / log($factor)); 
	$pow = min($pow, count($units) - 1); 
	// does unit for this exist?
	while (!isset($units[$pow])) $pow--;
	$value /= pow($factor, $pow);

	$text = round($value, $precision) . html_entity_decode('&nbsp;') . $units[$pow]; 
	if (wrap_setting('decimal_point') !== '.')
		$text = str_replace('.', wrap_setting('decimal_point'), $text);
	return $text;
}

/**
 * formats an integer into a readable byte representation
 *
 * @param int $bytes
 * @param int $precision
 * @return string
 */
function wrap_bytes($bytes, $precision = 1) { 
	$units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
	if (!wrap_is_int($bytes)) $bytes = wrap_byte_to_int($bytes);
	return _wrap_unit_format($bytes, $precision, $units, 1024);
}

/**
 * format abbreviated byte sizes into integer values
 *
 * @param string $value
 * @return int
 */
function wrap_byte_to_int($value) {
	switch (substr($value, -1)) {
		case 'K': return substr($value, 0, -1) * 1024;
		case 'M': return substr($value, 0, -1) * pow(1024, 2);
		case 'G': return substr($value, 0, -1) * pow(1024, 3);
		case 'T': return substr($value, 0, -1) * pow(1024, 4);
		case 'P': return substr($value, 0, -1) * pow(1024, 5);
		case 'E': return substr($value, 0, -1) * pow(1024, 6);
		case 'Z': return substr($value, 0, -1) * pow(1024, 7);
		case 'Y': return substr($value, 0, -1) * pow(1024, 8);
		case 'R': return substr($value, 0, -1) * pow(1024, 9);
		case 'Q': return substr($value, 0, -1) * pow(1024, 10);
	}
	return $value;
}

/**
 * formats a numeric value into a readable gram representation
 *
 * @param int $gram
 * @param int $precision
 * @return string
 */
function wrap_gram($gram, $precision = 1) {
	$units = [
		-3 => 'ng', -2 => 'µg', -1 => 'mg', 0 => 'g', 1 => 'kg',
		2 => 't', 3 => 'kt', 4 => 'Mt', 5 => 'Gt'
	];
	return _wrap_unit_format($gram, $precision, $units);
}

/**
 * formats a numeric value into a readable meter representation
 *
 * @param int $meters
 * @param int $precision
 * @return string
 */
function wrap_meters($meters, $precision = 1) {
	$units = [
		-9 => 'nm', -6 => 'µm', -3 => 'mm', -2 => 'cm', 0 => 'm', 3 => 'km'
	];
	return _wrap_unit_format($meters, $precision, $units, 10);
}

/**
 * formats a numeric value into a direction with N E S W
 *
 * @param int $value
 * @param int $precision
 * @return string
 */
function wrap_bearing($value, $precision = 1) {
	if (strstr($value, '/')) {
		$value = explode('/', $value);
		$value = $value[0]/$value[1];
	}
	if ($value < 0) $value = 360 - $value;
	$text = round($value, $precision).'° ';
	if (wrap_setting('decimal_point') !== '.')
		$text = str_replace('.', wrap_setting('decimal_point'), $text);

	$units = wrap_reference('bearings', 'all') ?? [];

	$check = $value + 11.25;
	if ($check >= 360) $check -= 360;
	$chosen = null;
	$last_direction = null;
	foreach ($units as $deg => $direction) {
		if ($value == $deg) {
			$chosen = $direction;
			break;
		}
		if ($check >= $deg) {
			$last_direction = $direction;
			continue;
		}
	}
	if (!$chosen) $chosen = $last_direction;
	if (!$chosen) return $text;

	$text .= sprintf(
		'<abbr title="%s">%s</abbr>',
		$chosen['long'],
		$chosen['short']
	);
	return $text;
}

/**
 * format a geographical coordinate (latitude)
 * 
 * @param double $value
 * @param string $format
 * @return string
 */
function wrap_latitude($value, $format = 'dms') {
	return wrap_coordinate($value, 'lat', $format);
}

/**
 * format a geographical coordinate (longitude)
 * 
 * @param double $value
 * @param string $format
 * @return string
 */
function wrap_longitude($value, $format = 'dms') {
	return wrap_coordinate($value, 'lon', $format);
}

/**
 * formats an altitude with meters and above/below sea level
 *
 * @param double $value
 * @param int $precision
 * @return string
 */
function wrap_altitude($value, $precision = 2) {
	$formatted = wrap_meters(abs($value), $precision);
	if ($value > 0) {
		return wrap_text('%s above sea level', ['values' => [$formatted]]);
	}
	return wrap_text('%s below sea level', ['values' => [$formatted]]);
}

/**
 * output of a geographical coordinate (latitude or longitude)
 * 19°41'59"N 98°50'38"W / 19.6996°N 98.8440°W / 19.6996; -98.8440
 *
 * @param double $value value of coordinate, e. g. 69.34829922
 * @param string $orientation ('lat' or 'lon')
 * @param string $format output
 *		'dms' = degree + minute + second; 'deg' = degree, 'dm' = degree + minute,
 *		'dec' = decimal value; all may be appended by =other, e. g. dms=deg
 * @return string
 */
function wrap_coordinate($value, $orientation, $format = 'dms') {
	if ($value === NULL) return '';
	if ($value === false) return '';
	
	$hemisphere = ($value >= 0) ? '+' : '-';
	if ($value < 0) $value = substr($value, 1); // get rid of - sign)
	switch ($orientation) {
		case 'latitude':
		case 'lat':
			$hemisphere_text = $hemisphere === '+' ? 'North' : 'South';
			break;
		case 'longitude':
		case 'lon':
			$hemisphere_text = $hemisphere === '+' ? 'East' : 'West';
			break;
		default:
			return '';
	}
	$hemisphere_text = wrap_text(substr($hemisphere_text, 0, 1), ['context' => $hemisphere_text]);
/*
	@todo allow HTML abbreviation, but this would rather be in zzwrap/format.inc.php
	$hemisphere_text = sprintf('<abbr title="%s">%s</abbr>'
		, wrap_text($hemisphere_text), wrap_text(substr($hemisphere_text, 0, 1), ['context' => $hemisphere_text])
	);
*/

	// Output in desired format
	$coord = [];
	$formats = explode('=', $format);
	foreach ($formats as $format) {
		switch ($format) {
		case 'o':
			$coord[] = $hemisphere_text;
			break;
		case 'deg':	// 98.8440°W
			$coord[] = _wrap_coordinate_decimal($value).'&#176;'.wrap_setting('geo_spacer').$hemisphere_text;
			break;
		case 'dec':	// -98.8440
			$coord[] = $hemisphere._wrap_coordinate_decimal($value);
			break;
		case 'dm':	// 98°50.6333'W
			$min = _wrap_coordinate_decimal(round(($value - floor($value)) * 60, wrap_setting('geo_rounding')));
			$coord[] = floor($value).'&#176;'.wrap_setting('geo_spacer').($min ? $min.'&#8242;'.wrap_setting('geo_spacer') : '').$hemisphere_text;
			break;
		case 'dms':	// 98°50'38"W
		default:
			if (!is_numeric($value)) return $value;
			// transform decimal value to seconds and round first!
			$deg = intval($value);
			$sec = round(($value - $deg) * 3600, wrap_setting('geo_rounding'));
			$min = intval($sec) - (intval($sec) % 60); // min in seconds
			// sec can now have up to 14 decimal places because of float operations, round last two to get sensible value
			$sec = round($sec - $min, 12);
			$min /= 60;
			$coord[] = $deg.'&#176;'.wrap_setting('geo_spacer')
				.(($min OR $sec) ? $min.'&#8242;'.wrap_setting('geo_spacer') : '')
				.($sec ? _wrap_coordinate_decimal($sec).'&#8243;'.wrap_setting('geo_spacer') : '')
				.$hemisphere_text;
			break;
		}
	}
	if (!$coord) return false;
	if (count($coord) == 1)
		$coord = $coord[0];
	else
		$coord = '('.$coord[0].' = '.$coord[1].')';
	return $coord;
}

/**
 * formats a number depending on language with . or ,
 *
 * @param string $number
 * @return string $number
 */
function _wrap_coordinate_decimal($number) {
	// replace . with , where appropriate
	$number = str_replace('.', wrap_setting('decimal_point'), $number);
	return $number;
}

/**
 * normalizes input to NFC
 * Canonical normalization
 *
 * @param string $input
 * @return string
 */
function wrap_normalize($input) {
	static $replacements = [];

	if (wrap_setting('character_set') !== 'utf-8') return $input;
	if (!$input) return $input;
	if (is_numeric($input)) return $input;
	if (!is_string($input)) return $input; // e. g. subrecords

	if (class_exists("Normalizer", $autoload = false)) {
		$output = normalizer_normalize($input, Normalizer::FORM_C);
		if (!$output) return $input;
		return $output;
	}
	
	if (!$replacements) {
		$normalization = wrap_tsv_parse('unicode-normalization');
		foreach ($normalization as $line) {
			if ($line[0] === '-') continue;
			$replacements[_wrap_hex2chars($line[0])] = _wrap_hex2chars($line[3]);
		}
	}
	foreach ($replacements as $search => $replace) {
		if (!strstr($input, $search)) continue;
		$input = str_replace($search, $replace, $input);
	}
	return $input;
}

/**
 * reformat hexadecimal codes to characters
 * on a byte basis, so resulting characters might be unicode as well
 * e. g. "c3 84" to "Ä"
 *
 * @param string $string hexadecimal codepoints separated by space
 * @return string
 */
function _wrap_hex2chars($string) {
	$codes = explode(' ', $string);
	$string = '';
	foreach ($codes as $code) {
		$string .= chr(hexdec($code));
	}
	return $string;
}

/**
 * convert string to punycode
 *
 * @param string $string
 * @return string
 */
function wrap_punycode_encode($string) {
	if (!function_exists('idn_to_ascii')) {
		wrap_error(['Need function `idn_to_ascii` to check value %s, but it does not exist.', ['values' => [$string]]]);
		return $string;
	}
	return idn_to_ascii($string);
}

/**
 * convert punycode to UTF-8 string
 *
 * @param string $string
 * @return string
 */
function wrap_punycode_decode($string) {
	$host = parse_url($string, PHP_URL_HOST);
	if (!$host) return $string;
	$subdomains = explode('.', $host);
	foreach ($subdomains as $index => $part) {
		if (substr($part, 0, 4) !== 'xn--') continue;
		if (!function_exists('idn_to_utf8')) {
			wrap_error(['missing function `idn_to_utf8`'], E_USER_NOTICE);
			continue;
		}
		$subdomains[$index] = idn_to_utf8($part);
	}
	$host_new = implode('.', $subdomains);
	if ($host_new === $host) return $string;
	$string = str_replace($host, $host_new, $string);
	return $string;
}

/**
 * format a time
 *
 * @param string $time
 * @param string $format
 * @return string
 */
function wrap_time($time, $format = false) {
	if (empty($format)) $format = 'H:i';
	return date($format, strtotime($time));
}

/**
 * resolve arithmetic expression in a string or return numeric value
 *
 * Supports + - * / and numbers (decimal . or ,). No brackets, powers or roots.
 * Useful for test data or config values like "86400*7".
 *
 * @param mixed $value number or string expression (e.g. "86401*4")
 * @return int|float|false calculated number, or false if invalid
 */
function wrap_calc($value) {
	if (is_int($value) || is_float($value)) {
		return $value;
	}
	if (!is_string($value) || $value === '') {
		return false;
	}
	$check = trim($value);
	$check = str_replace(' ', '', $check);
	// remove non-breaking space
	if (wrap_setting('character_set') === 'utf-8') {
		$check = str_replace(chr(194).chr(160), '', $check);
	} else {
		$check = str_replace(chr(160), '', $check);
	}
	// first character must not be / or *
	// NULL: possible feature: return doubleval $check to get at least something
	if (!preg_match('~^[0-9.,+-][0-9.,\+\*\/-]*$~', $check)) {
		return false;
	}
	// put a + at the beginning, so all parts with real numbers start with 
	// arithmetic symbols
	if (!in_array(substr($check, 0, 1), ['-', '+'])) {
		$check = '+'.$check;
	}
	preg_match_all('~([-+/*])([0-9.,]+)~', $check, $tokens);
	$values = $tokens[2];
	// go through all parts and solve the '.' and ',' problem
	foreach ($values as $index => $val) {
		if (($dot = strpos($val, '.')) !== false && ($comma = strpos($val, ',')) !== false) {
			if ($dot > $comma) {
				$values[$index] = str_replace(',', '', $val);
			} else {
				$values[$index] = str_replace('.', '', $val);
				$values[$index] = str_replace(',', '.', $values[$index]);
			}
		// must not: enter values like 1,000 and mean 1000!
		} elseif (strpos($val, ',') !== false) {
			$values[$index] = str_replace(',', '.', $val);
		}
		// too many dots: this does not work (could be a mistyped date)
		if (substr_count($values[$index], '.') > 1) {
			return false;
		}
		$values[$index] = floatval($values[$index]);
	}
	$operators = $tokens[1];
	$idx = count($operators) - 1;

	// 1: division, replace it with multiplication (*1/n)
	// in order to be able to check multiplication tokens backwards
	foreach ($operators as $i => $op) {
		if ($op !== '/') continue;
		// division by zero? e. g. in GPS EXIF data 0/0
		if ($values[$i] == 0) return false;
		$operators[$i] = '*';
		$values[$i] = 1 / $values[$i];
	}

	// 2: multiplication
	while ($idx >= 0) {
		if ($operators[$idx] === '*') {
			$values[$idx - 1] *= $values[$idx];
		}
		$idx--;
	}

	// 3: addition and substraction
	$sum = 0;
	foreach ($operators as $i => $op) {
		if ($op === '-') $sum -= $values[$i];
		elseif ($op === '+') $sum += $values[$i];
	}
	// Return int when whole number so comparison with JSON-decoded expected works
	if ($sum === (float)(int)$sum) {
		return (int)$sum;
	}
	return $sum;
}

/**
 * format a duration
 *
 * @param int $duration duration
 * @param string $unit (optional) unit of duration, defaults to 'second'
 * @param string $format
 * @return string
 */
function wrap_duration($duration, $unit = 'second', $format = '') {
	if (!$format) $format = wrap_setting('duration_format');

	$data = [
		'year' => 0, 'week' => 0, 'day' => 0,
		'hour' => 0, 'minute' => 0, 'second' => 0
	];
	$seconds = [
		'year' => 86400 * 365, 'week' => 86400 * 7, 'day' => 86400,
		'hour' => 3600, 'minute' => 60, 'second' => 0
	];
	if ($unit !== 'second') {
		if (!in_array($unit, array_keys($seconds))) {
			wrap_error(['Unit %s not recognized for calculating duration.', ['values' => [$unit]]]);
			return $duration;
		}
		$duration *= $seconds[$unit];
	}
	switch (true) {
		case $duration >= $seconds['year']:
			if ($format !== 'H:i') {
				$data['year'] = intval(floor($duration / $seconds['year']));
				$duration -= $data['year'] * $seconds['year'];
			}
		case $duration >= $seconds['week']:
			if ($format !== 'H:i') {
				$data['week'] = intval(floor($duration / $seconds['week']));
				$duration -= $data['week'] * $seconds['week'];
			}
		case $duration >= $seconds['day']:
			if ($format !== 'H:i') {
				$data['day'] = intval(floor($duration / $seconds['day']));
				$duration -= $data['day'] * $seconds['day'];
			}
		case $duration >= $seconds['hour']:
			$data['hour'] = intval(floor($duration / $seconds['hour']));
			$duration -= $data['hour'] * $seconds['hour'];
		case $duration >= $seconds['minute']:
			$data['minute'] = intval(floor($duration / $seconds['minute']));
			$duration -= $data['minute'] * $seconds['minute'];
		default:
			$data['second'] = $duration;
			break;
	}

	$out = [];
	switch ($format) {
	case 'long':
		foreach ($data as $type => $count) {
			if (!$count) continue;
			if ($count === 1) $out[] = wrap_text('1 '.$type);
			else $out[] = wrap_text('%d '.$type.'s', ['values' => $count]);
		}
		return implode(', ', $out);
	case 'H:i':
		return sprintf('%d:%02d', $data['hour'], $data['minute']);
	}
}

/**
 * do some automatic replacement for a better typography
 *
 * @param string $text
 * @param string $lang ISO 2 letter code
 * @return string $text
 */
function wrap_typo_cleanup($text, $lang = '') {
	if (!trim($text)) return $text;
	$new_text = '';
	$skip = 0;
	$html_open = false;
	$placeholder_open = false;
	$quotation_marks_open_single = false;
	$quotation_marks_open_double = false;
	$is_url = false;

	if (!$lang) {
		if (wrap_setting('default_source_language'))
			$lang = wrap_setting('default_source_language');
		else
			$lang = wrap_setting('lang');
	}
	$quotation_marks_format = wrap_setting('quotation_marks['.$lang.']') ?? $lang;

	// most specific first: format aliases, regional tags, then language prefixes
	switch (true) {
	case $quotation_marks_format === 'de-guillemets':
		$qm_double_open = '»';
		$qm_double_close = '«';
		$qm_single_open = '›';
		$qm_single_close = '‹';
		break;
	case wrap_lang_match($quotation_marks_format, 'de-CH'):
	case wrap_lang_match($quotation_marks_format, 'it-CH'):
	case wrap_lang_match($quotation_marks_format, 'fr'):
	case $quotation_marks_format === 'ch':
		if ($quotation_marks_format === 'ch')
			wrap_error('quotation_marks format "ch" is deprecated; use lang de-CH/fr-CH/it-CH or quotation_marks[lang] = de-guillemets', E_USER_DEPRECATED);
		$qm_double_open = '«';
		$qm_double_close = '»';
		$qm_single_open = '‹';
		$qm_single_close = '›';
		break;
	case wrap_lang_match($quotation_marks_format, 'de'):
		$qm_double_open = '„';
		$qm_double_close = '“';
		$qm_single_open = '‚';
		$qm_single_close = '‘';
		break;
	case wrap_lang_match($quotation_marks_format, 'en'):
	default:
		$qm_double_open = '“';
		$qm_double_close = '”';
		$qm_single_open = '‘';
		$qm_single_close = '’';
		break;
	}

	for ($i = 0; $i < mb_strlen($text); $i++) {
		$letter = mb_substr($text, $i, 1);
		if ($skip) {
			$skip--;
			continue;
		}
		if ($html_open AND $letter !== '>') {
			$new_text .= $letter;
			continue;
		}
		if ($placeholder_open) {
			if (mb_substr($text, $i, 6) === '%%%%%%') {
				$new_text .= '%%%%%%';
				$skip = 5;
			} elseif (mb_substr($text, $i, 3) === '%%%') {
				$new_text .= '%%%';
				$skip = 2;
				$placeholder_open = false;
			} else {
				$new_text .= $letter;
			}
			continue;
		}
		if ($is_url) {
			if ($letter === "\n") $is_url = false;
			$new_text .= $letter;
			continue;
		}
		if ($letter === '<' AND mb_substr($text, $i, 7) === '<script') {
			$skip = mb_strpos($text, '</script>', $i) - $i + mb_strlen('</script>');
			$new_text .= mb_substr($text, $i, $skip);
			continue;
		}
		switch ($letter) {
		case '<':
			if (!in_array(mb_substr($text, $i + 1, 1), ['>', ' '])) $html_open = true;
			break;
		case '>':
			if ($html_open) $html_open = false;
			break;
		case '%':
			if (mb_substr($text, $i, 6) !== '%%%%%%' AND mb_substr($text, $i, 3) === '%%%')
				$placeholder_open = !$placeholder_open;
			break;
		case '"':
			if ($quotation_marks_open_double) {
				$letter = $qm_double_close;
				$quotation_marks_open_double = false;
			} else {
				$letter = $qm_double_open;
				$quotation_marks_open_double = true;
			}
			break;
		case "'":
			if (preg_match("/^\S'\S$/", mb_substr($text, $i - 1, 3))) {
				// inside a word: apostrophe, not quotation mark
				$letter = '’';
			} elseif (!$quotation_marks_open_single AND preg_match("/^\S' $/", mb_substr($text, $i - 1, 3))) {
				// at the end of a word without opening quotation mark: apostrophe, not quotation mark
				$letter = '’';
			} else {
				if ($quotation_marks_open_single) {
					$letter = $qm_single_close;
					$quotation_marks_open_single = false;
				} else {
					$letter = $qm_single_open;
					$quotation_marks_open_single = true;
				}
			}
			break;
			break;
		case '´':
			$letter = '’';
			break;
		case '`':
			if (preg_match('/^\S`\S$/', mb_substr($text, $i - 1, 3))) {
				$letter = '’';
			}
			break;
		case '-':
			if (preg_match('/^\S - \S$/', mb_substr($text, $i - 2, 5))) {
				$letter = '–';
			} elseif (preg_match('/^\d-\d$/', mb_substr($text, $i - 1, 3))) {
				$letter = '–';
			}
			break;
		case '.':
			if (preg_match('/^\.\.\.$/', mb_substr($text, $i, 3))) {
				$letter = '…';
				$skip = 2;
			}
			break;
		case ':':
			if (preg_match('/^]: $/', mb_substr($text, $i -1, 3))) {
				$is_url = true;
			}
			break;
		case '!':
			if (preg_match('/^!\[.+?]\(.+?\)/', mb_substr($text, $i), $matches)) {
				if (!empty($matches[0])) {
					$skip = mb_strlen($matches[0]) -1;
					$letter = $matches[0];
					break;
				}
			}
			$letter = '!';
			break;
		case '[':
			if (preg_match('/^\[.+?]\(.+?\)/', mb_substr($text, $i), $matches)) {
				if (!empty($matches[0])) {
					$skip = mb_strlen($matches[0]) -1;
					$letter = $matches[0];
					break;
				}
			}
			$letter = '[';
			break;
		case 'x':
			if (preg_match('/^ x $/', mb_substr($text, $i -1, 3))) {
				$letter = '×';
			}
			break;
		default:
			break;
		}
		$new_text .= $letter;
	}

	// non-breaking spaces
	$nbsp = ' '; // this is not a space but a non-breaking space
	$cfg = wrap_cfg_files('nbsp-'.$lang);
	if ($cfg) {
		if (!empty($cfg['abbreviations'])) {
			foreach ($cfg['abbreviations'] as $abbr => $explanation) {
				if (!stristr($new_text, $abbr)) continue;
				// @todo: \W*…\W*
				// @todo: support ucfirst() for abbreviations at beginning of sentence
				$pattern = sprintf('/%s/', str_replace('.', '\.', $abbr)); 
				$replace = str_replace(" ", $nbsp, $abbr);
				$new_text = preg_replace($pattern, $replace, $new_text);
			}
		}
		// @todo add missing spaces in abbreviations
		// @todo support units

		// @todo somewhere else, allow to replace these abbreviations with abbr title="" for output
	}

	return $new_text;
}

/**
 * return placeholder for formatting
 *
 * @param string $placeholder
 * @return string
 */
function wrap_placeholder($placeholder) {
	switch ($placeholder) {
	case 'mysql_date_format':
		switch (true) {
			case wrap_lang_match(wrap_setting('lang'), 'de'): return '%d.%m.%Y';
			case wrap_lang_match(wrap_setting('lang'), 'en'): return '%d/%m/%Y';
			default: return '%Y-%m-%d';
		}
		break;
	default:
		wrap_error(['Placeholder %s not found.', ['values' => [wrap_html_escape($placeholder)]]]);	
		return '';
	}
}

/**
 * add quotes as necessary for .cfg files
 *
 * @param string $string
 * @return string
 */
function wrap_cfg_quote($string) {
	$quote = false;
	$quoted_strings = [
		'(', ')', "\n", "\r", "'", "no", "yes", " ", "none"
	];
	$string = trim($string);
	foreach ($quoted_strings as $quoted) {
		if (!stristr($string, $quoted)) continue;
		return sprintf('"%s"', $string);
	}
	return $string;
}

/**
 * get profile links from profiles (setting or configuration)
 *
 * reads data from profiles.cfg, will be overwritten with general setting `profiles`
 * via settings table, modules.json or wrap_setting()
 *
 * format:
 * [unique_internal_key]
 * url = https://example.org/%s
 * route = example_profile
 * title = profile for club on example.org
 * scope[] = contact/club
 * active = 1
 * fields[] = identifiers[identifier]
 * fields_scope = identifiers/code
 * route is a wrap_path() key and is used instead of url
 * with fields_scope, only the first matching row is used
 * @param array $data
 *		requires fields category_id, identifier, further fields in fields[] definition
 * @return array
 */
function wrap_profiles($data) {
	$profiles = wrap_cfg_files('profiles');
	$profiles = wrap_array_merge($profiles, wrap_setting('profiles'));

	$my_profiles = [];
	foreach ($profiles as $profile) {
		if (!is_array($profile)) $profile = ['url' => $profile];
		if (isset($profile['active']) AND !$profile['active']) continue;
		if (isset($profile['scope'])) {
			$scope_found = false;
			foreach ($profile['scope'] as $scope) {
				if ($data['category_id'] !== wrap_category_id($scope)) continue;
				$scope_found = true;
			}
			if (!$scope_found) continue;
		}
		$title = isset($profile['title']) ? _wrap_profiles_lang($profile['title']) : NULL;
		$route = $profile['route'] ?? '';
		$url = isset($profile['url']) ? _wrap_profiles_lang($profile['url']) : '';
		$fields = $profile['fields'] ?? ['identifier'];
		$values = [];
		foreach ($fields as $field) {
			if (strstr($field, '[')) {
				$field = explode('[', $field);
				if (!array_key_exists($field[0], $data)) continue 2;
				$field[1] = rtrim($field[1], ']');
				foreach ($data[$field[0]] as $line) {
					if (!isset($line[$field[1]])) continue 3;
					if (!isset($profile['fields_scope'])) {
						$values[] = $line[$field[1]];
						continue 3;
					}
					if ($line['category_id'] !== wrap_category_id($profile['fields_scope'])) continue;
					$values[] = $line[$field[1]];
					break;
				}
			} else {
				if (!array_key_exists($field, $data)) continue 2;
				$values[] = $data[$field];
			}
		}
		if (!$values) continue;
		if ($route) {
			$url = wrap_path($route, $values, ['hide_missing' => true]);
			if (!$url) continue;
		} else {
			if (!$url) continue;
			$url = vsprintf($url, $values);
		}
		$my_profiles[] = ['title' => $title, 'url' => $url];
	}
	return $my_profiles;
}

/**
 * get correct key per language
 *
 * @param mixed $value
 * @return string
 */
function _wrap_profiles_lang($value) {
	if (!is_array($value)) return $value;
	// language?
	if (array_key_exists(wrap_setting('lang'), $value)) return $value[wrap_setting('lang')];
	// language not found, return first element
	return reset($value);
}

/**
 * hyphenate some very long strings (add &shy)
 * (if hyphens: auto is not wanted or hyphens: manual is used)
 *
 * @param string $word
 * @return string
 */
function wrap_hyphenate($word) {
	foreach (wrap_setting('hyphenate_before') as $string) {
		if (!strstr($word, $string)) continue;
		$word = str_replace($string, '&shy;'.$string, $word);
	}
	foreach (wrap_setting('hyphenate_after') as $string) {
		if (!strstr($word, $string)) continue;
		$word = str_replace($string, $string.'&shy;', $word);
	}
	return $word;
}

/**
 * cut text after a given length, trying to preserve words
 *
 * @param string $str
 * @param int $max_length (optional)
 * @param string $suffix (optional)
 * @return string
 */
function wrap_word_cut($str, $max_length = 0, $suffix = '…') {
	if (!$max_length) $max_length = wrap_setting('format_word_cut_length');
	if (!$max_length) return $str;
    if (mb_strlen($str) <= $max_length)
        return $str;

    $cut_point = $max_length;
    $break_chars = [' ', '-', "\n"];
    $str = str_replace("\r\n", "\n", $str);
    $str = str_replace("\r", "\n", $str);

    while ($cut_point > 0 && !in_array(mb_substr($str, $cut_point, 1), $break_chars, true))
        $cut_point--;

    if ($cut_point === 0)
        return mb_substr($str, 0, $max_length).' '.$suffix;

    return mb_substr($str, 0, $cut_point).$suffix;
}

/**
 * adds id to headings
 *
 * @param string $text
 * @return string
 */
function wrap_heading_id($text) {
	if (!$text) return $text;
	$text = preg_replace_callback('~###(.*)~', '_wrap_heading_id_set', $text);
	$text = markdown($text);
	return $text;
}

function _wrap_heading_id_set($string) {
	return trim($string[0]).' {#'.strtolower(wrap_filename($string[1])).'}';
}

/**
 * normalize file path, i. e. get rid of .. and .
 *
 * @param mixed $paths
 * @param string $return return as string or array, defaults to string
 * @return mixed
 */
function wrap_filepath($paths, $return = 'string') {
	if (!$paths) return $paths;
	if (!is_array($paths))
		$paths = [$paths];
	else
		$return = 'multiarray';

	foreach ($paths as $index => $path) {
		$start_slash = str_starts_with($path, '/') ? '/' : '';
		$parts = array_filter(explode('/', $path), 'strlen');
		// get rid of .. and .
		$folders = [];
		foreach ($parts as $part) {
			if ($part === '.') continue;
			if ($part === '..')
				array_pop($folders);
			else
				$folders[] = $part;
		}
		$new_paths[$index] = $folders;
		$new_paths_combined[$index] = $start_slash.implode('/', $folders);
	}
	switch ($return) {
		case 'array': return reset($new_paths);
		case 'multiarray': return $new_paths_combined;
		default: return reset($new_paths_combined);
	}
}

/**
 * clean a string for e-mail
 *
 * @param string $string
 * @return string
 */
function wrap_mailclean($string) {
	if (strstr($string, '.')) $string = str_replace('.', ' ', $string);
	return $string;
}
