<?php
/**
 * Utility Manifest Generator
 *
 * Scans the utility directory and regenerates lib/utility-loader.php with
 * named tiers derived from static call-site analysis:
 *
 * - shared: bootstrap, environment, security, config and shared lib code
 * - front:  shared plus front controllers, themes and feed entry points
 * - admin:  shared plus admin entry points, controllers and handlers
 * - api:    shared plus REST API entry points and controllers
 * - cli:    shared plus console, installer and tooling entry points
 *
 * It also writes a dead-candidate and call-site report for manual audit.
 * This tool should be run whenever a new utility file is added to
 * /lib/utility/ or when entry-point call sites change.
 *
 * Usage: php generate-utility-list.php [--output=path] [--report=path]
 *
 * @category Scan utility directory then regenerates the utility-loader.php file
 * @author  M.Noermoehammad
 * @license MIT
 */

/**
 * Static dependency analyzer and manifest generator for lib/utility/*.php.
 */
final class UtilityManifestGenerator
{
    /**
     * Application root directory (absolute, without trailing slash).
     *
     * @var string
     */
    private $root;

    /**
     * Utility PHP files keyed by basename.
     *
     * @var array<string, string>
     */
    private $utilityFiles = [];

    /**
     * Global utility function names (lowercase) mapped to defining file basename.
     *
     * @var array<string, string>
     */
    private $functionToFile = [];

    /**
     * Utility class/interface/trait names (lowercase) mapped to defining file basename.
     *
     * @var array<string, string>
     */
    private $classToFile = [];

    /**
     * Utility constant names (lowercase) mapped to defining file basename.
     *
     * @var array<string, string>
     */
    private $constantToFile = [];

    /**
     * Defined symbol names per utility file basename.
     *
     * @var array<string, array{functions: array<int, string>, classes: array<int, string>, constants: array<int, string>}>
     */
    private $definitions = [];

    /**
     * Direct utility-to-utility references keyed by basename.
     *
     * @var array<string, array<int, string>>
     */
    private $utilityDependencies = [];

    /**
     * Direct referencing areas keyed by utility basename then area name.
     *
     * @var array<string, array<string, bool>>
     */
    private $directAreas = [];

    /**
     * Token ids that can represent an identifier or qualified name.
     *
     * PHP 7.4 emits T_STRING for simple names; PHP 8.x can emit T_NAME_*.
     *
     * @var array<int, int>
     */
    private $nameTokenIds = [];

    /**
     * Create a generator rooted at the given application directory.
     *
     * @param string $root Application root directory.
     */
    public function __construct(string $root)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
        $this->nameTokenIds = [T_STRING];
        foreach (['T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE'] as $tokenName) {
            if (defined($tokenName)) {
                $this->nameTokenIds[] = constant($tokenName);
            }
        }
    }

    /**
     * Run the analysis and return generated loader content plus audit report.
     *
     * @return array{loader: string, report: string, tiers: array<string, array<int, string>>, dead: array<int, string>}
     */
    public function generate(): array
    {
        $this->indexUtilities();

        $groups = $this->sourceGroups();
        $exclusions = $this->sourceExclusions();
        foreach ($groups as $area => $paths) {
            $skip = isset($exclusions[$area]) ? $exclusions[$area] : [];
            $sources = $this->gatherPhpFiles($paths, $skip);
            foreach ($sources as $source) {
                $references = $this->scanReferences($source);
                foreach ($references as $utilityFile) {
                    $this->directAreas[$utilityFile][$area] = true;
                }
            }
        }

        $shared = $this->closure($this->areaDirectFiles('shared'));
        $tiers = ['shared' => array_keys($shared)];

        foreach (['front', 'admin', 'api', 'cli'] as $area) {
            $direct = array_merge(array_keys($shared), $this->areaDirectFiles($area));
            $tiers[$area] = array_keys($this->closure($direct));
        }

        foreach ($tiers as $area => $files) {
            sort($files);
            $tiers[$area] = array_values($files);
        }

        $dead = $this->deadCandidates($tiers);
        $directlyUnreferenced = $this->directlyUnreferenced();

        return [
            'loader' => $this->buildLoader($tiers),
            'report' => $this->buildReport($tiers, $dead, $directlyUnreferenced),
            'tiers' => $tiers,
            'dead' => $dead,
        ];
    }

    /**
     * Index utility definitions and utility-to-utility dependencies.
     *
     * @return void
     */
    private function indexUtilities(): void
    {
        $files = glob($this->root . '/lib/utility/*.php');
        if (!is_array($files)) {
            $files = [];
        }
        sort($files);

        foreach ($files as $file) {
            $basename = basename($file);
            $this->utilityFiles[$basename] = $file;
            $definitions = $this->extractDefinitions($file);
            $this->definitions[$basename] = $definitions;

            foreach ($definitions['functions'] as $function) {
                $this->functionToFile[strtolower($function)] = $basename;
            }
            foreach ($definitions['classes'] as $class) {
                $this->classToFile[strtolower($class)] = $basename;
            }
            foreach ($definitions['constants'] as $constant) {
                $this->constantToFile[strtolower($constant)] = $basename;
            }
        }

        foreach ($this->utilityFiles as $basename => $file) {
            $references = $this->scanReferences($file);
            $references = array_values(array_filter($references, static function ($dependency) use ($basename) {
                return $dependency !== $basename;
            }));
            if (!empty($references)) {
                $this->utilityDependencies[$basename] = $references;
            }
        }
    }

    /**
     * Extract global function, class and constant definitions from a utility file.
     *
     * @param string $file Absolute path to a PHP file.
     * @return array{functions: array<int, string>, classes: array<int, string>, constants: array<int, string>}
     */
    private function extractDefinitions(string $file): array
    {
        $source = file_get_contents($file);
        if ($source === false) {
            return ['functions' => [], 'classes' => [], 'constants' => []];
        }

        $tokens = token_get_all($source);
        $count = count($tokens);
        $functions = [];
        $classes = [];
        $constants = [];
        $stack = [];
        $pending = null;

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            $text = is_array($token) ? $token[1] : $token;

            if ($text === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $stack[] = $pending !== null ? $pending : 'block';
                $pending = null;
                continue;
            }

            if ($text === '}') {
                array_pop($stack);
                continue;
            }

            if (!is_array($token)) {
                continue;
            }

            if (in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT], true)) {
                $previous = $this->previousSignificantToken($tokens, $i);
                if (is_array($previous) && $previous[0] === T_NEW) {
                    continue;
                }
                $pending = 'class';
                for ($j = $i + 1; $j < $count; $j++) {
                    $next = $tokens[$j];
                    if (is_array($next) && $next[0] === T_WHITESPACE) {
                        continue;
                    }
                    if (is_array($next) && $next[0] === T_STRING) {
                        $classes[] = $next[1];
                    }
                    break;
                }
                continue;
            }

            if ($token[0] === T_FUNCTION) {
                $pending = 'function';
                if (in_array('class', $stack, true)) {
                    continue;
                }
                for ($j = $i + 1; $j < $count; $j++) {
                    $next = $tokens[$j];
                    if (is_array($next) && $next[0] === T_WHITESPACE) {
                        continue;
                    }
                    if ($next === '&') {
                        continue;
                    }
                    if (is_array($next) && $next[0] === T_STRING) {
                        $functions[] = $next[1];
                    }
                    break;
                }
                continue;
            }

            if ($token[0] === T_CONST) {
                if (in_array('class', $stack, true)) {
                    continue;
                }
                for ($j = $i + 1; $j < $count; $j++) {
                    $next = $tokens[$j];
                    if (is_array($next) && $next[0] === T_WHITESPACE) {
                        continue;
                    }
                    if (is_array($next) && $next[0] === T_STRING) {
                        $constants[] = $next[1];
                    }
                    break;
                }
                continue;
            }

            if ($token[0] === T_STRING && strtolower($token[1]) === 'define') {
                for ($j = $i + 1; $j < $count; $j++) {
                    $next = $tokens[$j];
                    if (is_array($next) && $next[0] === T_WHITESPACE) {
                        continue;
                    }
                    if ($next === '(') {
                        continue;
                    }
                    if (is_array($next) && $next[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $constants[] = trim($next[1], "'\" ");
                    }
                    break;
                }
            }
        }

        return [
            'functions' => array_values(array_unique($functions)),
            'classes' => array_values(array_unique($classes)),
            'constants' => array_values(array_unique($constants)),
        ];
    }

    /**
     * Scan a PHP source file and return referenced utility basenames.
     *
     * @param string $file Absolute path to a PHP file.
     * @return array<int, string> Unique referenced utility basenames.
     */
    private function scanReferences(string $file): array
    {
        $source = file_get_contents($file);
        if ($source === false) {
            return [];
        }

        $tokens = token_get_all($source);
        $count = count($tokens);
        $hits = [];

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }

            if (in_array($token[0], $this->nameTokenIds, true)) {
                $name = $token[1];
                $separator = strrpos($name, '\\');
                if ($separator !== false) {
                    $name = substr($name, $separator + 1);
                }
                $lower = strtolower($name);
                if ($lower === '') {
                    continue;
                }

                $previous = $this->previousSignificantToken($tokens, $i);
                $next = $this->nextSignificantToken($tokens, $i);

                $previousText = is_array($previous) ? $previous[1] : $previous;
                $isDeclaration = is_array($previous)
                    && in_array($previous[0], [T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_CONST], true);
                $isMember = is_array($previous)
                    && in_array($previous[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
                if ($previousText === '?->') {
                    $isMember = true;
                }

                if (isset($this->functionToFile[$lower]) && !$isDeclaration && !$isMember) {
                    if ($next === '(') {
                        $hits[] = $this->functionToFile[$lower];
                    }
                }

                if (isset($this->classToFile[$lower]) && !$isDeclaration && !$isMember) {
                    $hits[] = $this->classToFile[$lower];
                }

                if (isset($this->constantToFile[$lower]) && !$isMember) {
                    $hits[] = $this->constantToFile[$lower];
                }

                continue;
            }

            if (in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                $literal = trim($token[1], "'\" ");
                $lower = strtolower($literal);
                if (isset($this->functionToFile[$lower])) {
                    $hits[] = $this->functionToFile[$lower];
                }
                if (isset($this->classToFile[$lower])) {
                    $hits[] = $this->classToFile[$lower];
                }
                if (isset($this->constantToFile[$lower])) {
                    $hits[] = $this->constantToFile[$lower];
                }

                if (preg_match_all('/[A-Za-z0-9_-]+\.php/', $token[1], $matches)) {
                    foreach ($matches[0] as $match) {
                        if (isset($this->utilityFiles[$match])) {
                            $hits[] = $match;
                        }
                    }
                }
            }
        }

        return array_values(array_unique($hits));
    }

    /**
     * Return the previous significant token before an index.
     *
     * @param array<int, mixed> $tokens Token stream.
     * @param int $index Current token index.
     * @return mixed Previous significant token, or null.
     */
    private function previousSignificantToken(array $tokens, int $index)
    {
        for ($j = $index - 1; $j >= 0; $j--) {
            $token = $tokens[$j];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $token;
        }

        return null;
    }

    /**
     * Return the next significant token after an index.
     *
     * @param array<int, mixed> $tokens Token stream.
     * @param int $index Current token index.
     * @return mixed Next significant token, or null.
     */
    private function nextSignificantToken(array $tokens, int $index)
    {
        $count = count($tokens);
        for ($j = $index + 1; $j < $count; $j++) {
            $token = $tokens[$j];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $token;
        }

        return null;
    }

    /**
     * Return root-relative source groups used for tier call-site analysis.
     *
     * @return array<string, array<int, string>> Area name to absolute paths.
     */
    private function sourceGroups(): array
    {
        $r = $this->root;

        return [
            'shared' => [
                $r . '/lib/main.php',
                $r . '/lib/common.php',
                $r . '/lib/options.php',
                $r . '/lib/Autoloader.php',
                $r . '/lib/autoload-aliases.php',
                $r . '/lib/autoload-aliases-map.php',
                $r . '/lib/core',
                $r . '/lib/dao',
                $r . '/lib/model',
                $r . '/lib/service',
                $r . '/lib/validator',
            ],
            'front' => [
                $r . '/index.php',
                $r . '/atom.php',
                $r . '/rss.php',
                $r . '/sitemap.php',
                $r . '/comments-post.php',
                $r . '/fetch-comments.php',
                $r . '/check-headers.php',
                $r . '/public/themes',
                $r . '/lib/controller/DownloadController.php',
                $r . '/lib/controller/LocaleController.php',
                $r . '/lib/controller/SearchController.php',
                $r . '/lib/handler/ArchiveHandler.php',
                $r . '/lib/handler/BlogHandler.php',
                $r . '/lib/handler/CategoryHandler.php',
                $r . '/lib/handler/DownloadHandler.php',
                $r . '/lib/handler/FrontRequestHandler.php',
                $r . '/lib/handler/HandlerRegistry.php',
                $r . '/lib/handler/HomeHandler.php',
                $r . '/lib/handler/PageHandler.php',
                $r . '/lib/handler/PostHandler.php',
                $r . '/lib/handler/PrivacyHandler.php',
                $r . '/lib/handler/TagHandler.php',
            ],
            'admin' => [
                $r . '/admin',
                $r . '/lib/controller/CommentController.php',
                $r . '/lib/controller/ConfigurationController.php',
                $r . '/lib/controller/DownloadAdminController.php',
                $r . '/lib/controller/ExportController.php',
                $r . '/lib/controller/ImportController.php',
                $r . '/lib/controller/LanguageController.php',
                $r . '/lib/controller/MediaController.php',
                $r . '/lib/controller/MenuController.php',
                $r . '/lib/controller/PageController.php',
                $r . '/lib/controller/PluginController.php',
                $r . '/lib/controller/PostController.php',
                $r . '/lib/controller/ReplyController.php',
                $r . '/lib/controller/ThemeController.php',
                $r . '/lib/controller/TopicController.php',
                $r . '/lib/controller/TranslationController.php',
                $r . '/lib/controller/UserController.php',
                $r . '/lib/handler/AdminActionCommand.php',
                $r . '/lib/handler/AdminActionRegistry.php',
                $r . '/lib/handler/admin',
                $r . '/lib/dto/PostRequestDto.php',
                $r . '/lib/dto/UploadedFileDto.php',
                $r . '/lib/service/ExportService.php',
                $r . '/lib/service/MigrationService.php',
            ],
            'api' => [
                $r . '/api',
                $r . '/lib/controller/api',
                $r . '/lib/controller/ApiController.php',
                $r . '/lib/dto/api',
            ],
            'cli' => [
                $r . '/bin',
                $r . '/bin/scriptlog',
                $r . '/install',
                $r . '/lib/console',
                $r . '/lib/service/ExportService.php',
                $r . '/lib/service/MigrationService.php',
            ],
        ];
    }

    /**
     * Return source files excluded from an area (scanned by another tier).
     *
     * ExportService and MigrationService are constructed by admin entry points
     * and CLI export/import commands (lib/console), so their exporter/importer
     * utility classes belong to the admin and cli tiers, not shared/front/api.
     *
     * @return array<string, array<int, string>> Area name to excluded paths.
     */
    private function sourceExclusions(): array
    {
        $r = $this->root;

        return [
            'shared' => [
                $r . '/lib/service/ExportService.php',
                $r . '/lib/service/MigrationService.php',
            ],
        ];
    }

    /**
     * Gather PHP files under one or more paths.
     *
     * @param array<int, string> $paths Files or directories.
     * @param array<int, string> $exclude Absolute paths to skip.
     * @return array<int, string> Absolute file paths.
     */
    private function gatherPhpFiles(array $paths, array $exclude = []): array
    {
        $excluded = [];
        foreach ($exclude as $path) {
            $excluded[str_replace('\\', '/', $path)] = true;
        }

        $out = [];
        foreach ($paths as $path) {
            if (is_file($path)) {
                $normalized = str_replace('\\', '/', $path);
                if (!isset($excluded[$normalized])) {
                    $out[] = $path;
                }
                continue;
            }
            if (!is_dir($path)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $pathname = str_replace('\\', '/', $file->getPathname());
                if (isset($excluded[$pathname])) {
                    continue;
                }
                if (strpos($pathname, '/lib/vendor/') !== false
                    || strpos($pathname, '/lib/core/HTMLPurifier') !== false
                    || strpos($pathname, '/lib/utility/') !== false) {
                    continue;
                }
                $out[] = $file->getPathname();
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Return utility files directly referenced by an area.
     *
     * @param string $area Area name.
     * @return array<int, string> Utility basenames.
     */
    private function areaDirectFiles(string $area): array
    {
        $files = [];
        foreach ($this->directAreas as $utilityFile => $areas) {
            if (isset($areas[$area])) {
                $files[] = $utilityFile;
            }
        }

        return $files;
    }

    /**
     * Compute the transitive utility dependency closure for a file set.
     *
     * @param array<int, string> $seed Utility basenames.
     * @return array<string, bool> Set keyed by utility basename.
     */
    private function closure(array $seed): array
    {
        $set = [];
        $queue = [];
        foreach ($seed as $file) {
            if (isset($this->utilityFiles[$file]) && !isset($set[$file])) {
                $set[$file] = true;
                $queue[] = $file;
            }
        }

        while (!empty($queue)) {
            $file = array_pop($queue);
            if (empty($this->utilityDependencies[$file])) {
                continue;
            }
            foreach ($this->utilityDependencies[$file] as $dependency) {
                if (!isset($set[$dependency])) {
                    $set[$dependency] = true;
                    $queue[] = $dependency;
                }
            }
        }

        return $set;
    }

    /**
     * Return utility files not reachable from any entry-point tier.
     *
     * @param array<string, array<int, string>> $tiers Tier name to file list.
     * @return array<int, string> Sorted dead-candidate basenames.
     */
    private function deadCandidates(array $tiers): array
    {
        $referenced = [];
        foreach (['front', 'admin', 'api', 'cli'] as $tier) {
            foreach ($tiers[$tier] as $file) {
                $referenced[$file] = true;
            }
        }

        $dead = [];
        foreach (array_keys($this->utilityFiles) as $file) {
            if (!isset($referenced[$file])) {
                $dead[] = $file;
            }
        }
        sort($dead);

        return $dead;
    }

    /**
     * Return utility files with no direct reference from any analyzed area.
     *
     * @return array<int, string> Sorted basenames.
     */
    private function directlyUnreferenced(): array
    {
        $referenced = [];
        foreach (array_keys($this->directAreas) as $file) {
            $referenced[$file] = true;
        }

        $unreferenced = [];
        foreach (array_keys($this->utilityFiles) as $file) {
            if (!isset($referenced[$file])) {
                $unreferenced[] = $file;
            }
        }
        sort($unreferenced);

        return $unreferenced;
    }

    /**
     * Build the generated utility-loader.php source.
     *
     * @param array<string, array<int, string>> $tiers Tier name to file list.
     * @return string Generated PHP source.
     */
    private function buildLoader(array $tiers): string
    {
        $all = array_keys($this->utilityFiles);
        sort($all);

        $content = "<?php\n";
        $content .= "/**\n";
        $content .= " * GENERATED UTILITY LOADER FILE.\n";
        $content .= " * DO NOT EDIT THIS FILE MANUALLY.\n";
        $content .= " * Run 'php generate-utility-list.php' to regenerate this list.\n";
        $content .= " *\n";
        $content .= " * Tier lists are complete sets (shared files included).\n";
        $content .= " * load_core_utilities() remains the full-set compatibility fallback.\n";
        $content .= " */\n\n";

        $content .= "if (!function_exists('load_core_utilities')) {\n";
        $content .= "    /**\n";
        $content .= "     * Load every utility file in lib/utility/.\n";
        $content .= "     *\n";
        $content .= "     * @return void\n";
        $content .= "     */\n";
        $content .= "    function load_core_utilities()\n";
        $content .= "    {\n";
        $content .= "        static \$loaded = false;\n";
        $content .= "        if (\$loaded) {\n";
        $content .= "            return;\n";
        $content .= "        }\n";
        $content .= "        \$loaded = true;\n\n";
        $content .= "        \$utility_files = [\n";
        foreach ($all as $file) {
            $content .= "        '" . $file . "',\n";
        }
        $content .= "    ];\n\n";
        $content .= "        \$utility_dir = __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR;\n";
        $content .= "        foreach (\$utility_files as \$file) {\n";
        $content .= "            require_once \$utility_dir . \$file;\n";
        $content .= "        }\n";
        $content .= "    }\n";
        $content .= "}\n\n";

        $content .= "if (!function_exists('load_utility_tier')) {\n";
        $content .= "    /**\n";
        $content .= "     * Load a named utility tier (shared plus the entry-point area).\n";
        $content .= "     *\n";
        $content .= "     * Unknown tier names fall back to the full utility set.\n";
        $content .= "     *\n";
        $content .= "     * @param string \$tier Tier name: shared, front, admin, api or cli.\n";
        $content .= "     * @return void\n";
        $content .= "     */\n";
        $content .= "    function load_utility_tier(\$tier = 'front')\n";
        $content .= "    {\n";
        $content .= "        \$utility_tiers = [\n";
        foreach (['shared', 'front', 'admin', 'api', 'cli'] as $tier) {
            $content .= "        '" . $tier . "' => [\n";
            foreach ($tiers[$tier] as $file) {
                $content .= "            '" . $file . "',\n";
            }
            $content .= "        ],\n";
        }
        $content .= "    ];\n\n";
        $content .= "        \$tier = strtolower((string) \$tier);\n";
        $content .= "        if (!isset(\$utility_tiers[\$tier])) {\n";
        $content .= "            load_core_utilities();\n";
        $content .= "            return;\n";
        $content .= "        }\n\n";
        $content .= "        \$utility_dir = __DIR__ . DIRECTORY_SEPARATOR . 'utility' . DIRECTORY_SEPARATOR;\n";
        $content .= "        foreach (\$utility_tiers[\$tier] as \$file) {\n";
        $content .= "            require_once \$utility_dir . \$file;\n";
        $content .= "        }\n";
        $content .= "    }\n";
        $content .= "}\n\n";

        $content .= "if (defined('SCRIPTLOG_ENTRY_TIER') && is_string(SCRIPTLOG_ENTRY_TIER)) {\n";
        $content .= "    load_utility_tier(SCRIPTLOG_ENTRY_TIER);\n";
        $content .= "} else {\n";
        $content .= "    load_core_utilities();\n";
        $content .= "}\n";

        return $content;
    }

    /**
     * Build the dead-candidate and call-site index report.
     *
     * @param array<string, array<int, string>> $tiers Tier name to file list.
     * @param array<int, string> $dead Dead-candidate basenames.
     * @param array<int, string> $directlyUnreferenced Directly unreferenced basenames.
     * @return string Markdown report.
     */
    private function buildReport(array $tiers, array $dead, array $directlyUnreferenced): string
    {
        $lines = [];
        $lines[] = '# Utility Tier Audit Report';
        $lines[] = '';
        $lines[] = 'Generated by `php generate-utility-list.php` from static call-site analysis.';
        $lines[] = '';
        $lines[] = '## Tier sizes';
        $lines[] = '';
        $lines[] = '| Tier | Files |';
        $lines[] = '|---|---|';
        foreach (['shared', 'front', 'admin', 'api', 'cli'] as $tier) {
            $lines[] = '| ' . $tier . ' | ' . count($tiers[$tier]) . ' |';
        }
        $lines[] = '| all utilities | ' . count($this->utilityFiles) . ' |';
        $lines[] = '';
        $lines[] = '## Dead candidates (unreachable after dependency closure)';
        $lines[] = '';
        $lines[] = 'Count: ' . count($dead);
        $lines[] = '';
        foreach ($dead as $file) {
            $lines[] = '- ' . $file;
        }
        $lines[] = '';
        $lines[] = '## Directly unreferenced (may still be needed through dependency closure)';
        $lines[] = '';
        $lines[] = 'Count: ' . count($directlyUnreferenced);
        $lines[] = '';
        foreach ($directlyUnreferenced as $file) {
            $lines[] = '- ' . $file;
        }
        $lines[] = '';
        $lines[] = '## Call-site index';
        $lines[] = '';
        $lines[] = '| Utility file | Defined symbols | Direct areas | Tiers |';
        $lines[] = '|---|---|---|---|';

        $tierMembership = [];
        foreach (['shared', 'front', 'admin', 'api', 'cli'] as $tier) {
            foreach ($tiers[$tier] as $file) {
                $tierMembership[$file][] = $tier;
            }
        }

        foreach (array_keys($this->utilityFiles) as $file) {
            $definitions = $this->definitions[$file];
            $symbols = array_merge($definitions['functions'], $definitions['classes'], $definitions['constants']);
            $areas = isset($this->directAreas[$file]) ? array_keys($this->directAreas[$file]) : [];
            sort($areas);
            $memberTiers = isset($tierMembership[$file]) ? $tierMembership[$file] : [];
            $lines[] = '| ' . $file
                . ' | ' . implode(', ', $symbols)
                . ' | ' . (empty($areas) ? '-' : implode(', ', $areas))
                . ' | ' . (empty($memberTiers) ? '-' : implode(', ', $memberTiers))
                . ' |';
        }
        $lines[] = '';

        return implode("\n", $lines) . "\n";
    }
}

/**
 * Parse CLI options for output and report paths.
 *
 * @param array<int, string> $argv Raw CLI arguments.
 * @param string $defaultOutput Default loader output path.
 * @param string $defaultReport Default report output path.
 * @return array{output: string, report: string} Resolved paths.
 */
function utility_manifest_parse_options(array $argv, string $defaultOutput, string $defaultReport): array
{
    $options = ['output' => $defaultOutput, 'report' => $defaultReport];

    foreach (array_slice($argv, 1) as $argument) {
        if (strpos($argument, '--output=') === 0) {
            $options['output'] = substr($argument, strlen('--output='));
        } elseif (strpos($argument, '--report=') === 0) {
            $options['report'] = substr($argument, strlen('--report='));
        }
    }

    return $options;
}

$defaultOutput = __DIR__ . '/lib/utility-loader.php';
$defaultReport = __DIR__ . '/build/utility-dead-candidates.md';
$options = utility_manifest_parse_options(
    isset($argv) ? $argv : [],
    $defaultOutput,
    $defaultReport
);

$generator = new UtilityManifestGenerator(__DIR__);
$result = $generator->generate();

$loaderContent = $result['loader'];
$reportContent = $result['report'];

if (file_put_contents($options['output'], $loaderContent) !== false) {
    echo "Successfully generated and updated: " . $options['output'] . "\n";
    echo "Total files listed: " . count($result['tiers']['shared']) . " shared, "
        . count($result['tiers']['front']) . " front, "
        . count($result['tiers']['admin']) . " admin, "
        . count($result['tiers']['api']) . " api, "
        . count($result['tiers']['cli']) . " cli\n";
} else {
    echo "ERROR: Could not write to " . $options['output'] . ". Check file permissions.\n";
}

$reportDir = dirname($options['report']);
if (!is_dir($reportDir)) {
    @mkdir($reportDir, 0775, true);
}

if (file_put_contents($options['report'], $reportContent) !== false) {
    echo "Dead-candidate report: " . $options['report'] . " ("
        . count($result['dead']) . " candidates)\n";
} else {
    echo "ERROR: Could not write report to " . $options['report'] . ".\n";
}
