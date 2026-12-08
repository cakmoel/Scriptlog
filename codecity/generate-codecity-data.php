<?php
/**
 * CodeCity data generator for Scriptlog.
 *
 * Applies CodeCity (Wettel) coarse-grained mapping:
 * - package/directory -> district
 * - class/interface/trait/file -> building
 * - NOM (number of methods/functions) -> building height
 * - NOA (number of attributes/properties) -> building base width/length
 * - LOC (lines of code) -> building color (dark gray low -> intense blue high)
 * - nesting level -> district color saturation (root dark, deep light)
 *
 * Scope/exclusions are aligned with project config:
 * - composer.json: config.vendor-dir, autoload.psr-4/classmap
 * - bin/phpmetrics: excludes lib/vendor and lib/core/HTMLPurifier
 * - phpmetrics.json: report config (informational)
 *
 * Source methodology: Wettel 2010a/2010b/2011 CodeCity publications in codecity/.
 */

declare(strict_types=1);

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    fwrite(STDERR, "Cannot resolve project root\n");
    exit(1);
}

/**
 * @return array<string, mixed>
 */
function readJsonFile(string $path): array
{
    if (!is_file($path)) {
        return [];
    }
    $raw = file_get_contents($path);
    if ($raw === false) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

$composer = readJsonFile($root . '/composer.json');
$phpmetrics = readJsonFile($root . '/phpmetrics.json');
$vendorDir = 'lib/vendor';
if (isset($composer['config']['vendor-dir']) && is_string($composer['config']['vendor-dir'])) {
    $vendorDir = trim($composer['config']['vendor-dir'], '/');
}

$autoloadPsr4 = [];
if (isset($composer['autoload']['psr-4']) && is_array($composer['autoload']['psr-4'])) {
    foreach ($composer['autoload']['psr-4'] as $ns => $paths) {
        foreach ((array) $paths as $p) {
            if (is_string($p) && $p !== '') {
                $autoloadPsr4[$ns] = trim($p, '/');
                break;
            }
        }
    }
}

// Scan scope: project source, aligned with bin/phpmetrics + app structure.
// bin/phpmetrics scans lib/controller,dao,dto,handler,model,service,utility,validator
// and lib/core excluding HTMLPurifier. We also include admin/api/install/themes and
// root PHP entry points for a complete project city.
$includeRoots = [
    'lib',
    'admin',
    'api',
    'install',
    'public/themes',
];

$excludePathFragments = [
    '/' . $vendorDir . '/',
    '/lib/core/HTMLPurifier/', // aligned with bin/phpmetrics; embedded third-party
    '/node_modules/',
    '/.git/',
    '/tmp/',
    '/tests/',
    '/e2e/',
    '/build/',
    '/benchmark/',
    '/docs/',
    '/codecity/',
    '/var/', // runtime/cache/logs
    '/phproject.php/', // standalone utility script, not part of Scriptlog project
];

/** @return bool */
function shouldExclude(string $rel, array $fragments): bool
{
    $normalized = '/' . str_replace('\\', '/', $rel) . '/';
    foreach ($fragments as $fragment) {
        if ($fragment !== '' && strpos($normalized, $fragment) !== false) {
            return true;
        }
    }
    return false;
}

/** @return array<int, string> */
function collectPhpFiles(string $root, array $includeRoots, array $excludePathFragments): array
{
    $result = [];
    foreach ($includeRoots as $includeRoot) {
        $dir = $root . '/' . $includeRoot;
        if (!is_dir($dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $path = $file->getPathname();
            if (substr($path, -4) !== '.php') {
                continue;
            }
            $rel = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);
            $rel = str_replace('\\', '/', $rel);
            if (shouldExclude($rel, $excludePathFragments)) {
                continue;
            }
            $result[] = $rel;
        }
    }

    foreach (glob($root . '/*.php') ?: [] as $path) {
        $rel = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);
        $rel = str_replace('\\', '/', $rel);
        if (!shouldExclude($rel, $excludePathFragments)) {
            $result[] = $rel;
        }
    }

    $result = array_values(array_unique($result));
    sort($result);
    return $result;
}

/**
 * @return array<string, mixed>
 */
function analyzeFile(string $root, string $rel): array
{
    $path = $root . '/' . $rel;
    $code = (string) file_get_contents($path);
    $lines = preg_split('/\R/', $code);
    $loc = is_array($lines) ? count($lines) : 0;

    $tokens = token_get_all($code);
    $namespace = '';
    $classes = [];
    $currentClass = null;
    $braceDepth = 0;
    $classBraceDepth = null;
    $functionCount = 0;

    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];
        if (is_array($t)) {
            $id = $t[0];
            if ($id === T_NAMESPACE) {
                $ns = '';
                for ($j = $i + 1; $j < $count; $j++) {
                    $tj = $tokens[$j];
                    if ($tj === ';' || $tj === '{') {
                        break;
                    }
                    $tNameQualified = defined('T_' . 'NAME_QUALIFIED') ? constant('T_' . 'NAME_QUALIFIED') : 314;
                    if (is_array($tj) && in_array($tj[0], [T_STRING, $tNameQualified, T_NS_SEPARATOR], true)) {
                        $ns .= $tj[1];
                    }
                }
                $namespace = trim($ns, '\\');
            }

            if (in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT], true)) {
                // Skip ::class and other non-declaration uses of the class keyword.
                $prev = $i - 1;
                while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
                    $prev--;
                }
                $isDeclaration = true;
                if ($prev >= 0) {
                    $prevToken = $tokens[$prev];
                    if (is_array($prevToken) && $prevToken[0] === T_PAAMAYIM_NEKUDOTAYIM) {
                        $isDeclaration = false;
                    } elseif ($prevToken === '::') {
                        $isDeclaration = false;
                    }
                }
                if ($isDeclaration) {
                    $name = null;
                    for ($j = $i + 1; $j < $count; $j++) {
                        $tj = $tokens[$j];
                        if (is_array($tj) && $tj[0] === T_STRING) {
                            $name = $tj[1];
                            break;
                        }
                        if ($tj === '{' || $tj === ';') {
                            break;
                        }
                    }
                    if ($name !== null) {
                        $classes[] = [
                            'name' => $name,
                            'fqn' => ($namespace !== '' ? $namespace . '\\' : '') . $name,
                            'kind' => token_name($id),
                            'nom' => 0,
                            'noa' => 0,
                        ];
                        $currentClass = count($classes) - 1;
                        $classBraceDepth = null;
                    }
                }
            }

            if ($id === T_FUNCTION) {
                $functionCount++;
                if ($currentClass !== null && $classBraceDepth !== null) {
                    $classes[$currentClass]['nom']++;
                }
            }

            if ($id === T_VARIABLE && $currentClass !== null && $classBraceDepth !== null) {
                $k = $i - 1;
                $sawVisibility = false;
                while ($k >= 0) {
                    $tk = $tokens[$k];
                    if (is_array($tk) && $tk[0] === T_WHITESPACE) {
                        $k--;
                        continue;
                    }
                    $tReadonly = defined('T_' . 'READONLY') ? constant('T_' . 'READONLY') : 363;
                    if (is_array($tk) && in_array($tk[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR, $tReadonly], true)) {
                        $sawVisibility = true;
                        $k--;
                        continue;
                    }
                    break;
                }
                if ($sawVisibility) {
                    $classes[$currentClass]['noa']++;
                }
            }
        } else {
            if ($t === '{') {
                $braceDepth++;
                if ($currentClass !== null && $classBraceDepth === null) {
                    $classBraceDepth = $braceDepth;
                }
            } elseif ($t === '}') {
                if ($currentClass !== null && $classBraceDepth !== null && $braceDepth === $classBraceDepth) {
                    $currentClass = null;
                    $classBraceDepth = null;
                }
                $braceDepth--;
                if ($braceDepth < 0) {
                    $braceDepth = 0;
                }
            }
        }
    }

    $buildings = [];
    if (empty($classes)) {
        $buildings[] = [
            'id' => $rel,
            'name' => basename($rel),
            'fqn' => $rel,
            'kind' => 'file',
            'file' => $rel,
            'namespace' => $namespace,
            'nom' => $functionCount,
            'noa' => preg_match_all('/\b(?:public|protected|private|var)\s+(?:static\s+)?\$/', $code, $m) ?: 0,
            'loc' => $loc,
        ];
    } else {
        foreach ($classes as $class) {
            $buildings[] = [
                'id' => $rel . '#' . $class['fqn'],
                'name' => $class['name'],
                'fqn' => $class['fqn'],
                'kind' => strtolower(str_replace('T_', '', $class['kind'])),
                'file' => $rel,
                'namespace' => $namespace,
                'nom' => (int) $class['nom'],
                'noa' => (int) $class['noa'],
                'loc' => $loc,
            ];
        }
    }

    return ['file' => $rel, 'buildings' => $buildings];
}

$phpFiles = collectPhpFiles($root, $includeRoots, $excludePathFragments);
$buildings = [];
foreach ($phpFiles as $rel) {
    $meta = analyzeFile($root, $rel);
    foreach ($meta['buildings'] as $b) {
        $pkg = str_replace('\\', '/', dirname($rel));
        if ($pkg === '.') {
            $pkg = 'root';
        }
        $b['package'] = $pkg;
        $b['nestingLevel'] = $pkg === 'root' ? 0 : substr_count($pkg, '/') + 1;
        $buildings[] = $b;
    }
}

usort($buildings, function ($a, $b) {
    return strcmp($a['package'] . '/' . $a['name'], $b['package'] . '/' . $b['name']);
});

$data = [
    'meta' => [
        'project' => isset($composer['name']) ? $composer['name'] : 'Scriptlog',
        'generatedAt' => gmdate('c'),
        'source' => 'CodeCity (Wettel) coarse-grained mapping',
        'mappings' => [
            'package_or_directory' => 'district',
            'class_interface_trait_or_file' => 'building',
            'NOM' => 'height',
            'NOA' => 'base width/length',
            'LOC' => 'color (dark gray low -> intense blue high)',
            'nestingLevel' => 'district color saturation (root dark -> deep light)',
        ],
        'scope' => $includeRoots,
        'excludedPathFragments' => $excludePathFragments,
        'sources' => [
            'composer' => 'composer.json (name, config.vendor-dir, autoload.psr-4)',
            'phpmetrics' => 'bin/phpmetrics excludes HTMLPurifier; phpmetrics.json report config',
        ],
        'autoloadPsr4' => $autoloadPsr4,
        'phpmetricsReports' => isset($phpmetrics['report']) ? $phpmetrics['report'] : null,
        'fileCount' => count($phpFiles),
        'buildingCount' => count($buildings),
    ],
    'buildings' => $buildings,
];

$out = $root . '/codecity/codecity-data.json';
file_put_contents($out, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Wrote $out\n";
echo "Files: " . count($phpFiles) . ", buildings: " . count($buildings) . "\n";
