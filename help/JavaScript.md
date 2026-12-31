<!--
# zzwrap
# JavaScript function names
#
# Part of »Zugzwang Project«
# https://www.zugzwang.org/modules/zzwrap
#
# @author Gustaf Mossakowski <gustaf@koenige.org>
# @copyright Copyright © 2026 Gustaf Mossakowski
# @license http://opensource.org/licenses/lgpl-3.0.html LGPL-3.0
#
# Variables
# audience = programmer
-->

# JavaScript

These conventions apply to first-party scripts in a module’s
`behaviour` folder and to scripts written in templates. External
libraries in `www/_behaviour` keep their own names.

## Function names

Global functions use a short module prefix and camelCase after that
prefix.

- default: `defSubmitOnce`, `defAutosuggest`
- zzform: `zzformRemoveSuggestions`, `zzformRecordForm`
- other modules: a prefix from the module name, e. g.
  `mediadbToggleDropdown`

Helpers that stay inside an immediately invoked function do not need a
prefix: `setProgress`, `initPoll`.

Inline scripts in a template may use short unprefixed names when those
functions are only used on that page: `changestar`, `thumbnailSubmit`.

## Spelling

Use one spelling for a feature, matching the file name and the CSS
class: `autosuggest.js`, `defAutosuggest()`, `.autosuggest`.

## Existing names

Leave existing function names unchanged until the file is edited. When
you edit a file, use the names above for new or rewritten functions.
