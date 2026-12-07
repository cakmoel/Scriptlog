<?php

declare(strict_types=1);

namespace Scriptlog\Core;

defined('SCRIPTLOG') || die("Direct access not permitted");

/**
 * Parses Xdebug function traces into per-file and per-function memory costs.
 *
 * Xdebug 3 writes `memory_get_usage()` for every function entry and exit. This
 * class turns that stream into:
 *
 * - per-file peak heap growth for every `require`/`include` record;
 * - per-function peak growth and retained bytes;
 * - a token-based `Class::method` to declaring-file map so functions roll up
 *   to the architectural areas reported by {@see MemoryProfiler}.
 *
 * It never executes traced code and is safe to run on an untrusted trace file
 * produced by this project's own profiler.
 *
 * @category Core Class
 * @package  Scriptlog\Core
 * @author   M.Noermoehammad
 * @license  MIT
 * @version  1.0
 * @since    Since Release 1.15.0
 * @psalm-api
 */
final class XdebugMemoryTrace
{
    /**
     * Function names that include another file and therefore carry a target path.
     *
     * @var string[]
     */
    const INCLUDE_FUNCTIONS = array('require', 'require_once', 'include', 'include_once');

    /**
     * Parses a trace file (plain or gzip-compressed).
     *
     * @param string $path Path to the `.xt` or `.xt.gz` trace file.
     * @param string $root Application root used to relativise paths.
     * @return array<string,mixed> Aggregated trace data.
     */
    public static function parseFile(string $path, string $root = ''): array
    {
        if (!is_readable($path)) {
            return self::emptyResult();
        }

        return self::parseLines(self::readLines($path), $root);
    }

    /**
     * Parses trace lines.
     *
     * The input is deliberately `iterable` so tests can feed an array of lines
     * without creating a trace file.
     *
     * @param iterable<int,mixed> $lines Trace lines.
     * @param string               $root  Application root used to relativise paths.
     * @return array<string,mixed> Aggregated trace data.
     */
    public static function parseLines(iterable $lines, string $root = ''): array
    {
        $frames = array();
        $files = array();
        $functions = array();
        $samples = 0;
        $maxDepth = 0;
        $traceStart = null;
        $traceEnd = null;

        foreach ($lines as $line) {
            if (!is_string($line)) {
                continue;
            }

            $line = rtrim($line, "\r\n");

            if ($line === '') {
                continue;
            }

            if (strpos($line, 'TRACE START') === 0) {
                if (preg_match('/\[(.+?)\]/', $line, $matches) === 1) {
                    $traceStart = strtotime($matches[1]);
                }

                continue;
            }

            if (strpos($line, 'TRACE END') === 0) {
                if (preg_match('/\[(.+?)\]/', $line, $matches) === 1) {
                    $traceEnd = strtotime($matches[1]);
                }

                continue;
            }

            if (strpos($line, 'Version:') === 0 || strpos($line, 'File format:') === 0) {
                continue;
            }

            if (preg_match('/^\d+\t/', $line) !== 1) {
                continue;
            }

            $parts = explode("\t", $line);

            if (count($parts) < 5) {
                continue;
            }

            $level = (int) $parts[0];
            $kind = $parts[2];
            $memory = (int) $parts[4];

            if ($kind === '0') {
                $name = isset($parts[5]) ? $parts[5] : '';
                $include = isset($parts[7]) ? $parts[7] : '';

                $frames[$level] = array(
                    'name' => $name,
                    'include' => $include,
                    'entry' => $memory,
                    'peak' => $memory,
                );

                $samples++;

                if ($level > $maxDepth) {
                    $maxDepth = $level;
                }
            } elseif ($kind === '1') {
                if (isset($frames[$level])) {
                    $frame = $frames[$level];
                    $framePeak = $frame['peak'] > $memory ? $frame['peak'] : $memory;
                    $peakDelta = $framePeak - $frame['entry'];

                    if ($peakDelta < 0) {
                        $peakDelta = 0;
                    }

                    $retained = $frame['entry'] - $memory;

                    if (in_array($frame['name'], self::INCLUDE_FUNCTIONS, true) && $frame['include'] !== '') {
                        $includePath = self::relativize($frame['include'], $root);

                        if (!isset($files[$includePath])) {
                            $files[$includePath] = array('peak' => 0, 'retained' => 0, 'calls' => 0);
                        }

                        if ($peakDelta > $files[$includePath]['peak']) {
                            $files[$includePath]['peak'] = $peakDelta;
                        }

                        $files[$includePath]['retained'] += $retained;
                        $files[$includePath]['calls']++;
                    }

                    $functionName = $frame['name'];

                    if ($functionName !== '') {
                        if (!isset($functions[$functionName])) {
                            $functions[$functionName] = array('peak' => 0, 'retained' => 0, 'calls' => 0);
                        }

                        if ($peakDelta > $functions[$functionName]['peak']) {
                            $functions[$functionName]['peak'] = $peakDelta;
                        }

                        $functions[$functionName]['retained'] += $retained;
                        $functions[$functionName]['calls']++;
                    }

                    unset($frames[$level]);
                }
            } else {
                // Return-value records (`R`) and other metadata do not own a frame.
                continue;
            }

            for ($ancestor = 0; $ancestor < $level; $ancestor++) {
                if (isset($frames[$ancestor]) && $memory > $frames[$ancestor]['peak']) {
                    $frames[$ancestor]['peak'] = $memory;
                }
            }
        }

        $result = self::emptyResult();
        $result['files'] = $files;
        $result['functions'] = $functions;
        $result['samples'] = $samples;
        $result['max_depth'] = $maxDepth;
        $result['traced'] = $samples > 0;

        if ($traceStart !== null && $traceEnd !== null && $traceEnd >= $traceStart) {
            $result['duration'] = $traceEnd - $traceStart;
        }

        return $result;
    }

    /**
     * Reads a plain or gzip-compressed trace file line by line.
     *
     * @param string $path Trace file path.
     * @return \Generator<int,string> Trace lines.
     */
    public static function readLines(string $path): \Generator
    {
        if (!is_readable($path)) {
            return;
        }

        $handle = null;
        $isGzip = substr($path, -3) === '.gz' && function_exists('gzopen');

        if ($isGzip) {
            $handle = @gzopen($path, 'rb');
        }

        if ($handle === null || $handle === false) {
            $handle = @fopen($path, 'rb');
            $isGzip = false;
        }

        if ($handle === false) {
            return;
        }

        try {
            while (!feof($handle)) {
                $line = $isGzip ? @gzgets($handle) : @fgets($handle);

                if (!is_string($line)) {
                    break;
                }

                yield $line;
            }
        } finally {
            if ($isGzip) {
                @gzclose($handle);
            } else {
                @fclose($handle);
            }
        }
    }

    /**
     * Builds a `Class::method` / `function` to declaring-file map.
     *
     * @param array<int,mixed> $files Absolute PHP file paths.
     * @param string           $root  Application root used to relativise paths.
     * @return array<string,string> Symbol name => relative file path.
     */
    public static function buildSymbolMap(array $files, string $root = ''): array
    {
        $map = array();

        foreach ($files as $file) {
            if (!is_string($file) || !is_readable($file)) {
                continue;
            }

            $code = @file_get_contents($file);

            if (!is_string($code) || $code === '') {
                continue;
            }

            $symbols = self::parseSymbolSource($code, self::relativize($file, $root));

            foreach ($symbols as $name => $relativeFile) {
                $map[$name] = $relativeFile;
            }
        }

        return $map;
    }

    /**
     * Extracts function and method declarations from a PHP source string.
     *
     * This is best-effort static analysis: it understands namespaces, classes,
     * interfaces, traits, methods, namespaced functions and skips anonymous
     * classes. It does not resolve `use function` aliases.
     *
     * @param string $code       PHP source code.
     * @param string $fileName   File label recorded in the map.
     * @return array<string,string> Symbol name => file label.
     */
    public static function parseSymbolSource(string $code, string $fileName): array
    {
        $map = array();
        $tokens = token_get_all($code);

        $namespace = '';
        $class = '';
        $classDepth = 0;
        $pendingClass = '';
        $pendingAnonymous = false;
        $anonymousDepths = array();
        $depth = 0;
        $tokenCount = count($tokens);

        for ($i = 0; $i < $tokenCount; $i++) {
            $token = $tokens[$i];

            if (is_string($token)) {
                if ($token === '{') {
                    $depth++;

                    if ($pendingAnonymous) {
                        $anonymousDepths[] = $depth;
                        $pendingAnonymous = false;
                    } elseif ($pendingClass !== '') {
                        $class = $pendingClass;
                        $classDepth = $depth;
                        $pendingClass = '';
                    }
                } elseif ($token === '}') {
                    if ($anonymousDepths !== array() && $anonymousDepths[count($anonymousDepths) - 1] === $depth) {
                        array_pop($anonymousDepths);
                    }

                    if ($class !== '' && $depth === $classDepth) {
                        $class = '';
                        $classDepth = 0;
                    }

                    $depth = ($depth > 0) ? ($depth - 1) : 0;
                }

                continue;
            }

            $tokenId = $token[0];

            if ($tokenId === T_NAMESPACE) {
                $namespace = self::readNamespaceName($tokens, $i + 1);
                $class = '';
                $pendingClass = '';
                $pendingAnonymous = false;
                continue;
            }

            if ($tokenId === T_CLASS || $tokenId === T_INTERFACE || $tokenId === T_TRAIT) {
                $previous = self::previousSignificantTokenId($tokens, $i);

                if ($previous === T_NEW) {
                    $pendingClass = '';
                    $pendingAnonymous = true;
                    continue;
                }

                if ($previous === T_DOUBLE_COLON) {
                    $pendingClass = '';
                    continue;
                }

                $name = self::nextStringToken($tokens, $i + 1);
                $pendingClass = $name !== '' ? $name : '';
                continue;
            }

            if ($tokenId === T_FUNCTION) {
                if ($anonymousDepths !== array()) {
                    continue;
                }

                $name = self::nextFunctionName($tokens, $i + 1);

                if ($name === '') {
                    continue;
                }

                $prefix = $namespace !== '' ? $namespace . '\\' : '';

                if ($class !== '') {
                    $prefix .= $class . '::';
                }

                $map[$prefix . $name] = $fileName;
            }
        }

        return $map;
    }

    /**
     * Resolves a traced function name to its declaring file.
     *
     * @param string                $name    Function name from the trace.
     * @param array<string,string>  $symbols Map from {@see XdebugMemoryTrace::buildSymbolMap()}.
     * @param string                $root    Application root.
     * @return string|null Relative file path, or null when unresolved.
     */
    public static function resolveFunctionFile(string $name, array $symbols, string $root = ''): ?string
    {
        if ($name === '' || $name === '{main}') {
            return null;
        }

        if (isset($symbols[$name])) {
            return $symbols[$name];
        }

        // Xdebug renders instance calls as `Class->method`; the symbol map
        // uses the declaration form `Class::method`.
        $normalized = str_replace('->', '::', $name);

        if ($normalized !== $name && isset($symbols[$normalized])) {
            return $symbols[$normalized];
        }

        if (preg_match('/\{closure:(.+?):\d+/', $name, $matches) === 1) {
            return self::relativize($matches[1], $root);
        }

        return null;
    }

    /**
     * Returns an empty aggregation result.
     *
     * @return array<string,mixed>
     */
    public static function emptyResult(): array
    {
        return array(
            'files' => array(),
            'functions' => array(),
            'samples' => 0,
            'max_depth' => 0,
            'duration' => 0,
            'traced' => false,
        );
    }

    /**
     * Relativises a trace path against the application root.
     *
     * @param string $path Absolute path.
     * @param string $root Application root.
     * @return string Relative path when inside the root, otherwise the input.
     */
    public static function relativize(string $path, string $root): string
    {
        return MemoryProfiler::relativize($path, $root);
    }

    /**
     * Reads a namespace name starting at the given token offset.
     *
     * @param array<int,mixed> $tokens Token stream.
     * @param int              $start  Offset after the `namespace` keyword.
     * @return string Namespace without leading/trailing separators.
     */
    private static function readNamespaceName(array $tokens, int $start): string
    {
        $name = '';
        $count = count($tokens);

        for ($i = $start; $i < $count; $i++) {
            $token = $tokens[$i];

            if (is_string($token)) {
                if ($token === ';' || $token === '{') {
                    break;
                }

                $name .= $token;
                continue;
            }

            if ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }

            $name .= $token[1];
        }

        return trim($name, '\\');
    }

    /**
     * Returns the next significant token id at or after the given offset.
     *
     * @param array<int,mixed> $tokens Token stream.
     * @param int              $start  Offset to inspect.
     * @return int|null Token id, or null for a single-character token.
     */
    private static function previousSignificantTokenId(array $tokens, int $start): ?int
    {
        for ($i = $start - 1; $i >= 0; $i--) {
            $token = $tokens[$i];

            if (is_string($token)) {
                return null;
            }

            if ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }

            return $token[0];
        }

        return null;
    }

    /**
     * Returns the next `T_STRING` token text after the given offset.
     *
     * @param array<int,mixed> $tokens Token stream.
     * @param int              $start  Offset to inspect.
     * @return string Token text, or an empty string.
     */
    private static function nextStringToken(array $tokens, int $start): string
    {
        $count = count($tokens);

        for ($i = $start; $i < $count; $i++) {
            $token = $tokens[$i];

            if (is_string($token)) {
                continue;
            }

            if ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }

            if ($token[0] === T_STRING) {
                return $token[1];
            }

            return '';
        }

        return '';
    }

    /**
     * Returns the declared function name after the `function` keyword.
     *
     * Closures return an empty string.
     *
     * @param array<int,mixed> $tokens Token stream.
     * @param int              $start  Offset after the `function` keyword.
     * @return string Function or method name.
     */
    private static function nextFunctionName(array $tokens, int $start): string
    {
        $count = count($tokens);

        for ($i = $start; $i < $count; $i++) {
            $token = $tokens[$i];

            if (is_string($token)) {
                if ($token === '&') {
                    continue;
                }

                return '';
            }

            if ($token[0] === T_WHITESPACE || $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }

            if ($token[0] === T_STRING) {
                return $token[1];
            }

            return '';
        }

        return '';
    }
}
