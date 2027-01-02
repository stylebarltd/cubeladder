<?php

use Cake\Cache\Engine\FileEngine;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Log\Engine\FileLog;
use Cake\Mailer\Transport\MailTransport;
use function Cake\Core\env;

return [
    /*
     * Debug Level:
     *
     * Production Mode:
     * false: No error messages, errors, or warnings shown.
     *
     * Development Mode:
     * true: Errors and warnings shown.
     */
    'debug' => filter_var(env('DEBUG', false), FILTER_VALIDATE_BOOLEAN),

    /*
     * Configure basic information about the application.
     *
     * - namespace - The namespace to find app classes under.
     * - defaultLocale - The default locale for translation, formatting currencies and numbers, date and time.
     * - encoding - The encoding used for HTML + database connections.
     * - base - The base directory the app resides in. If false this
     *   will be auto-detected.
     * - dir - Name of app directory.
     * - webroot - The webroot directory.
     * - wwwRoot - The file path to webroot.
     * - baseUrl - To configure CakePHP to *not* use mod_rewrite and to
     *   use CakePHP pretty URLs, remove these .htaccess
     *   files:
     *      /.htaccess
     *      /webroot/.htaccess
     *   And uncomment the baseUrl key below.
     * - fullBaseUrl - A base URL to use for absolute links. When set to false (default)
     *   CakePHP generates required value based on `HTTP_HOST` environment variable.
     *   However, you can define it manually to optimize performance or if you
     *   are concerned about people manipulating the `Host` header.
     * - imageBaseUrl - Web path to the public images/ directory under webroot.
     * - cssBaseUrl - Web path to the public css/ directory under webroot.
     * - jsBaseUrl - Web path to the public js/ directory under webroot.
     * - paths - Configure paths for non class-based resources. Supports the
     *   `plugins`, `templates`, `locales` subkeys, which allow the definition of
     *   paths for plugins, view templates and locale files respectively.
     */
    'App' => [
        'namespace' => 'App',
        'encoding' => env('APP_ENCODING', 'UTF-8'),
        'defaultLocale' => env('APP_DEFAULT_LOCALE', 'en_US'),
        'defaultTimezone' => env('APP_DEFAULT_TIMEZONE', 'UTC'),
        'base' => false,
        'dir' => 'src',
        'webroot' => 'webroot',
        'wwwRoot' => WWW_ROOT,
        //'baseUrl' => env('SCRIPT_NAME'),
        'fullBaseUrl' => false,
        'imageBaseUrl' => 'img/',
        'cssBaseUrl' => 'css/',
        'jsBaseUrl' => 'js/',
        'paths' => [
            'plugins' => [ROOT . DS . 'plugins' . DS],
            'templates' => [ROOT . DS . 'templates' . DS],
            'locales' => [RESOURCES . 'locales' . DS],
        ],
    ],

    /*
     * Security and encryption configuration
     *
     * - salt - A random string used in security hashing methods.
     *   The salt value is also used as the encryption key.
     *   You should treat it as extremely sensitive data.
     */
    'Security' => [
        'salt' => env('SECURITY_SALT'),
    ],

    /*
     * Apply timestamps with the last modified time to static assets (js, css, images).
     * Will append a querystring parameter containing the time the file was modified.
     * This is useful for busting browser caches.
     *
     * Set to true to apply timestamps when debug is true. Set to 'force' to always
     * enable timestamping regardless of debug value.
     */
    'Asset' => [
        //'timestamp' => true,
        // 'cacheTime' => '+1 year'
    ],

    /*
     * Configure the cache adapters.
     */
    'Cache' => [
        'default' => [
            'className' => FileEngine::class,
            'path' => CACHE,
            'url' => env('CACHE_DEFAULT_URL', null),
        ],

        /*
         * Cache for expensive, rarely-changing ranking/stat aggregates
         * (e.g. Players::index). Invalidated explicitly when new games are
         * imported (see ProcessLogsCommand); the duration is just a safety net.
         * Kept separate from the framework caches so it can be cleared as a
         * unit without touching schema/route caches, and so it is not reduced
         * to '+2 minutes' by debug mode.
         */
        'rankings' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_rankings_',
            'path' => CACHE . 'rankings' . DS,
            'serialize' => true,
            'duration' => '+6 hours',
            'url' => env('CACHE_RANKINGS_URL', null),
        ],

        /*
         * Live server status (Live::status). Very short lived: it only exists
         * so that many visitors polling the page do not each send UDP queries
         * to the game servers.
         */
        'live' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_live_',
            'path' => CACHE . 'live' . DS,
            'serialize' => true,
            // just under the 10 s refresh of the Live page
            'duration' => '+9 seconds',
        ],

        /*
         * Slower live data: the "on air" check in the navigation (polls every
         * public server when ours are empty - not worth doing every 5 s).
         */
        'live_slow' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_live_slow_',
            'path' => CACHE . 'live' . DS,
            'serialize' => true,
            'duration' => '+30 seconds',
        ],

        /*
         * Server list from the AssaultCube master server (AcMasterServerService).
         * Kept for a day so a flaky master still leaves us with the last good
         * list; the service itself refreshes it every Ladder.master.ttl seconds.
         */
        'master' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_master_',
            'path' => CACHE . 'master' . DS,
            'serialize' => true,
            'duration' => '+1 day',
        ],

        /*
         * Configure the cache used for general framework caching.
         * Translation cache files are stored with this configuration.
         * Duration will be set to '+2 minutes' in bootstrap.php when debug = true
         * If you set 'className' => 'Null' core cache will be disabled.
         */
        '_cake_translations_' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_cake_translations_',
            'path' => CACHE . 'persistent' . DS,
            'serialize' => true,
            'duration' => '+1 years',
            'url' => env('CACHE_CAKECORE_URL', null),
        ],

        /*
         * Configure the cache for model and datasource caches. This cache
         * configuration is used to store schema descriptions, and table listings
         * in connections.
         * Duration will be set to '+2 minutes' in bootstrap.php when debug = true
         */
        '_cake_model_' => [
            'className' => FileEngine::class,
            'prefix' => 'myapp_cake_model_',
            'path' => CACHE . 'models' . DS,
            'serialize' => true,
            'duration' => '+1 years',
            'url' => env('CACHE_CAKEMODEL_URL', null),
        ],
    ],

    /*
     * Configure the Error and Exception handlers used by your application.
     *
     * By default errors are displayed using Debugger, when debug is true and logged
     * by Cake\Log\Log when debug is false.
     *
     * In CLI environments exceptions will be printed to stderr with a backtrace.
     * In web environments an HTML page will be displayed for the exception.
     * With debug true, framework errors like Missing Controller will be displayed.
     * When debug is false, framework errors will be coerced into generic HTTP errors.
     *
     * Options:
     *
     * - `errorLevel` - int - The level of errors you are interested in capturing.
     * - `trace` - boolean - Whether backtraces should be included in
     *   logged errors/exceptions.
     * - `log` - boolean - Whether you want exceptions logged.
     * - `exceptionRenderer` - string - The class responsible for rendering uncaught exceptions.
     *   The chosen class will be used for both CLI and web environments. If you want different
     *   classes used in CLI and web environments you'll need to write that conditional logic as well.
     *   The conventional location for custom renderers is in `src/Error`. Your exception renderer needs to
     *   implement the `render()` method and return either a string or Http\Response.
     *   `errorRenderer` - string - The class responsible for rendering PHP errors. The selected
     *   class will be used for both web and CLI contexts. If you want different classes for each environment
     *   you'll need to write that conditional logic as well. Error renderers need to
     *   to implement the `Cake\Error\ErrorRendererInterface`.
     * - `skipLog` - array - List of exceptions to skip for logging. Exceptions that
     *   extend one of the listed exceptions will also be skipped for logging.
     *   E.g.:
     *   `'skipLog' => ['Cake\Http\Exception\NotFoundException', 'Cake\Http\Exception\UnauthorizedException']`
     * - `extraFatalErrorMemory` - int - The number of megabytes to increase the memory limit by
     *   when a fatal error is encountered. This allows
     *   breathing room to complete logging or error handling.
     * - `ignoredDeprecationPaths` - array - A list of glob-compatible file paths that deprecations
     *   should be ignored in. Use this to ignore deprecations for plugins or parts of
     *   your application that still emit deprecations.
     */
    'Error' => [
        'errorLevel' => E_ALL,
        'skipLog' => [],
        'log' => true,
        'trace' => true,
        'ignoredDeprecationPaths' => [],
    ],

    /*
     * Debugger configuration
     *
     * Define development error values for Cake\Error\Debugger
     *
     * - `editor` Set the editor URL format you want to use.
     *   By default atom, emacs, macvim, phpstorm, sublime, textmate, and vscode are
     *   available. You can add additional editor link formats using
     *   `Debugger::addEditor()` during your application bootstrap.
     * - `outputMask` A mapping of `key` to `replacement` values that
     *   `Debugger` should replace in dumped data and logs generated by `Debugger`.
     */
    'Debugger' => [
        'editor' => 'phpstorm',
    ],

    /*
     * Email configuration.
     *
     * By defining transports separately from delivery profiles you can easily
     * re-use transport configuration across multiple profiles.
     *
     * You can specify multiple configurations for production, development and
     * testing.
     *
     * Each transport needs a `className`. Valid options are as follows:
     *
     *  Mail   - Send using PHP mail function
     *  Smtp   - Send using SMTP
     *  Debug  - Do not send the email, just return the result
     *
     * You can add custom transports (or override existing transports) by adding the
     * appropriate file to src/Mailer/Transport. Transports should be named
     * 'YourTransport.php', where 'Your' is the name of the transport.
     */
    'EmailTransport' => [
        'default' => [
            'className' => MailTransport::class,
            /*
             * The keys host, port, timeout, username, password, client and tls
             * are used in SMTP transports
             */
            'host' => 'localhost',
            'port' => 25,
            'timeout' => 30,
            /*
             * It is recommended to set these options through your environment or app_local.php
             */
            //'username' => null,
            //'password' => null,
            'client' => null,
            'tls' => false,
            'url' => env('EMAIL_TRANSPORT_DEFAULT_URL', null),
        ],
    ],

    /*
     * Email delivery profiles
     *
     * Delivery profiles allow you to predefine various properties about email
     * messages from your application and give the settings a name. This saves
     * duplication across your application and makes maintenance and development
     * easier. Each profile accepts a number of keys. See `Cake\Mailer\Mailer`
     * for more information.
     */
    'Email' => [
        'default' => [
            'transport' => 'default',
            'from' => 'you@localhost',
            /*
             * Will by default be set to config value of App.encoding, if that exists otherwise to UTF-8.
             */
            //'charset' => 'utf-8',
            //'headerCharset' => 'utf-8',
        ],
    ],

    /*
     * Connection information used by the ORM to connect
     * to your application's datastores.
     *
     * ### Notes
     * - Drivers include Mysql Postgres Sqlite Sqlserver
     *   See vendor\cakephp\cakephp\src\Database\Driver for the complete list
     * - Do not use periods in database name - it may lead to errors.
     *   See https://github.com/cakephp/cakephp/issues/6471 for details.
     * - 'encoding' is recommended to be set to full UTF-8 4-Byte support.
     *   E.g set it to 'utf8mb4' in MariaDB and MySQL and 'utf8' for any
     *   other RDBMS.
     */
    'Datasources' => [
        /*
         * These configurations should contain permanent settings used
         * by all environments.
         *
         * The values in app_local.php will override any values set here
         * and should be used for local and per-environment configurations.
         *
         * Environment variable-based configurations can be loaded here or
         * in app_local.php depending on the application's needs.
         */
        'default' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'timezone' => 'UTC',

            /*
             * For MariaDB/MySQL the internal default changed from utf8 to utf8mb4, aka full utf-8 support
             */
            'encoding' => 'utf8mb4',

            /*
             * If your MySQL server is configured with `skip-character-set-client-handshake`
             * then you MUST use the `flags` config to set your charset encoding.
             * For e.g. `'flags' => [\PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4']`
             */
            'flags' => [],
            'cacheMetadata' => true,
            'log' => false,

            /*
             * Set identifier quoting to true if you are using reserved words or
             * special characters in your table or column names. Enabling this
             * setting will result in queries built using the Query Builder having
             * identifiers quoted when creating SQL. It should be noted that this
             * decreases performance because each query needs to be traversed and
             * manipulated before being executed.
             */
            'quoteIdentifiers' => false,

            /*
             * During development, if using MySQL < 5.6, uncommenting the
             * following line could boost the speed at which schema metadata is
             * fetched from the database. It can also be set directly with the
             * mysql configuration directive 'innodb_stats_on_metadata = 0'
             * which is the recommended value in production environments
             */
            //'init' => ['SET GLOBAL innodb_stats_on_metadata = 0'],
        ],

        /*
         * The test connection is used during the test suite.
         */
        'test' => [
            'className' => Connection::class,
            'driver' => Mysql::class,
            'persistent' => false,
            'timezone' => 'UTC',
            'encoding' => 'utf8mb4',
            'flags' => [],
            'cacheMetadata' => true,
            'quoteIdentifiers' => false,
            'log' => false,
            //'init' => ['SET GLOBAL innodb_stats_on_metadata = 0'],
        ],
    ],

    /*
     * Configures logging options
     */
    'Log' => [
        'debug' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'debug',
            'url' => env('LOG_DEBUG_URL', null),
            'scopes' => null,
            'levels' => ['notice', 'info', 'debug'],
        ],
        'error' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'error',
            'url' => env('LOG_ERROR_URL', null),
            'scopes' => null,
            'levels' => ['warning', 'error', 'critical', 'alert', 'emergency'],
        ],
        // To enable this dedicated query log, you need to set your datasource's log flag to true
        'queries' => [
            'className' => FileLog::class,
            'path' => LOGS,
            'file' => 'queries',
            'url' => env('LOG_QUERIES_URL', null),
            'scopes' => ['cake.database.queries'],
        ],
    ],

    /*
     * Session configuration.
     *
     * Contains an array of settings to use for session configuration. The
     * `defaults` key is used to define a default preset to use for sessions, any
     * settings declared here will override the settings of the default config.
     *
     * ## Options
     *
     * - `cookie` - The name of the cookie to use. Defaults to value set for `session.name` php.ini config.
     *    Avoid using `.` in cookie names, as PHP will drop sessions from cookies with `.` in the name.
     * - `cookiePath` - The url path for which session cookie is set. Maps to the
     *   `session.cookie_path` php.ini config. Defaults to base path of app.
     * - `timeout` - The time in minutes a session can be 'idle'. If no request is received in
     *    this duration, the session will be expired and rotated. Pass 0 to disable idle timeout checks.
     * - `defaults` - The default configuration set to use as a basis for your session.
     *    There are four built-in options: php, cake, cache, database.
     * - `handler` - Can be used to enable a custom session handler. Expects an
     *    array with at least the `engine` key, being the name of the Session engine
     *    class to use for managing the session. CakePHP bundles the `CacheSession`
     *    and `DatabaseSession` engines.
     * - `ini` - An associative array of additional 'session.*` ini values to set.
     *
     * Within the `ini` key, you will likely want to define:
     *
     * - `session.cookie_lifetime` - The number of seconds that cookies are valid for. This
     *    should be longer than `Session.timeout`.
     * - `session.gc_maxlifetime` - The number of seconds after which a session is considered 'garbage'
     *    that can be deleted by PHP's session cleanup behavior. This value should be greater than both
     *    `Sesssion.timeout` and `session.cookie_lifetime`.
     *
     * The built-in `defaults` options are:
     *
     * - 'php' - Uses settings defined in your php.ini.
     * - 'cake' - Saves session files in CakePHP's /tmp directory.
     * - 'database' - Uses CakePHP's database sessions.
     * - 'cache' - Use the Cache class to save sessions.
     *
     * To define a custom session handler, save it at src/Http/Session/<name>.php.
     * Make sure the class implements PHP's `SessionHandlerInterface` and set
     * Session.handler to <name>
     *
     * To use database sessions, load the SQL file located at config/schema/sessions.sql
     */
    'Session' => [
        'defaults' => 'php',
    ],

    /**
     * DebugKit configuration.
     *
     * Contains an array of configurations to apply to the DebugKit plugin, if loaded.
     * Documentation: https://book.cakephp.org/debugkit/5/en/index.html#configuration
     *
     * ## Options
     *
     *  - `panels` - Enable or disable panels. The key is the panel name, and the value is true to enable,
     *     or false to disable.
     *  - `includeSchemaReflection` - Set to true to enable logging of schema reflection queries. Disabled by default.
     *  - `safeTld` - Set an array of whitelisted TLDs for local development.
     *  - `forceEnable` - Force DebugKit to display. Careful with this, it is usually safer to simply whitelist
     *     your local TLDs.
     *  - `ignorePathsPattern` - Regex pattern (including delimiter) to ignore paths.
     *     DebugKit won’t save data for request URLs that match this regex.
     *  - `ignoreAuthorization` - Set to true to ignore Cake Authorization plugin for DebugKit requests.
     *     Disabled by default.
     *  - `maxDepth` - Defines how many levels of nested data should be shown in general for debug output.
     *     Default is 5. WARNING: Increasing the max depth level can lead to an out of memory error.
     *  - `variablesPanelMaxDepth` - Defines how many levels of nested data should be shown in the variables tab.
     *     Default is 5. WARNING: Increasing the max depth level can lead to an out of memory error.
     */
    'DebugKit' => [
        'forceEnable' => filter_var(env('DEBUG_KIT_FORCE_ENABLE', false), FILTER_VALIDATE_BOOLEAN),
        'safeTld' => env('DEBUG_KIT_SAFE_TLD', null),
        'ignoreAuthorization' => env('DEBUG_KIT_IGNORE_AUTHORIZATION', false),
    ],

    /**
     * TestSuite configuration.
     *
     * ## Options
     *
     *  - `errorLevel` - Defaults to `E_ALL`. Can be set to `false` to disable overwrite error level.
     *  - `fixtureStrategy` - Defaults to TruncateStrategy. Can be set to any class implementing FixtureStrategyInterface.
     */
    'TestSuite' => [
        'errorLevel' => null,
        'fixtureStrategy' => null,
    ],

    /*
     * Game servers shown on the Live page ('live' => false keeps a server
     * off that page but still available to Discord feeds and the per-server
     * match view). Keys match games.server_name
     * (see process_logs.sh). `port` is the GAME port; the extinfo/ping port
     * the page talks to is port + 1. Override / extend in app_local.php.
     */
    'Ladder' => [
        // Frontpage "longest streak" banner (off in production for now;
        // enabled locally via app_local.php).
        'streakBanner' => false,

        // Seasonal look (App\Service\Season): 'auto' = by date (Christmas, 20 Dec - 1 Jan),
        // 'christmas' = always on (to look at it), false = never.
        'season' => 'auto',

        // Protected clan tags (App\Service\ClanTags): only the profiles an admin
        // ticked as a member on their page are shown with the tag; everyone
        // else plays on, shown without it ("ZZ|Ducky" -> "Ducky").
        'protectedTags' => ['ZZ'],

        // Hall of Fame (App\Service\MapSizes): "Most Flags scored" and "Flag Helper" only count on
        // maps whose two flags stand at least this many cubes apart (config/flag_distance.json,
        // ac_toilet: 38). 40 takes out ac_toilet only; every other measured map has 40 or more
        // (Pola, 2026-12-26). 0 = no minimum.
        'hallOfFame' => ['minFlagDistance' => 40],

        // /run: the tabs that are open (FlagRun::TABS: 'flag', 'rungun', 'qr').
        // Flag run and Run & Gun are closed for now: no tab, and the server
        // refuses their runs and boards. Add them back here to reopen.
        'runTabs' => ['qr'],

        // Competitive ladder (/competitive, "Inter Games"): open to everyone and in
        // the main navigation while 'public' is on; off = admins only, no link.
        'competitive' => [
            'public' => true,
            // results of counted games (the match card) go to this Discord webhook;
            // null = the results channel (Ladder.discord.results.webhook)
            'results_webhook' => null,
            // the clan match servers whose games count (CompetitiveTracker)
            'servers' => ['shooty-1111', 'shooty-us-1111', 'pioac-5000', 'pioac-6000', 'mys-1111', 'mys-2222', 'mys-3333'],
            // the clans of /competitive/clans, by the tag in the players' names (CompetitiveClans):
            // who plays for a clan and the clan matches are worked out from the games
            'clans' => ['ZZ', 'HrC', 'SoF', 'O*', 'FTB', 'Wy6', 'oNe'],
            // the log folders of clan match servers that give us their logs (CompetitiveLogImport,
            // bin/cake competitive_logs): server key => ['url' => web listing of serverlog_*.txt files,
            // 'tz' => the time zone the server logs in, 'match' => part of the file names to take].
            // Set in app_local.php: the addresses hold an access token. The logs add kills, weapons,
            // streaks and login keys to the Inter Games only, never to the public ladder.
            'logs' => [],
        ],

        // /privacy: the privacy contact (an OVH mail redirect)
        'privacy' => ['email' => 'privacy@cubeladder.ovh'],

        'servers' => [
            // rule: aCKa servers first, then Banana and POTATO
            'acka-custom'    => ['name' => '[aCKa] Custom',      'host' => '54.36.188.74', 'port' => 9000],
            'acka-nostalgic' => ['name' => '[aCKa] Nostalgic',   'host' => '54.36.188.74', 'port' => 9002],
            'acka-assault'   => ['name' => '[aCKa] Assault',     'host' => '54.36.188.74', 'port' => 9999],
            'acka-europa'    => ['name' => '[aCKa] Europa',      'host' => '54.36.188.74', 'port' => 28765],
            'chobbz-banana'  => ['name' => 'Banana',  'host' => 'ac.cbz.ovh',   'port' => 1111],
            'chobbz-potato'  => ['name' => 'POTATO',  'host' => 'ac.cbz.ovh',   'port' => 2222],
            // Barry's B server (logs over FTP, see process_logs.sh); its log is in
            // New York time, the parser stores it in Berlin time like the others
            'barry-b'        => ['name' => 'B[] New York', 'host' => '107.173.23.18', 'port' => 28763, 'logTz' => 'America/New_York'],
            // Vortex servers (logs over their Cloudflare gateway, see fetch_vortex_logs.sh);
            // the USA West log is in Pacific time, the others log in UTC
            'vortex-usa-west'  => ['name' => 'Vortex CTF USA West',  'host' => '69.169.106.218', 'port' => 5625, 'logTz' => 'America/Los_Angeles'],
            'vortex-usa-east'  => ['name' => 'Vortex CTF USA East',  'host' => '64.20.59.2',     'port' => 5680, 'logTz' => 'UTC'],
            'vortex-brazil'    => ['name' => 'Vortex CTF Brazil',    'host' => '109.104.155.33', 'port' => 5533, 'logTz' => 'UTC'],
            'vortex-germany'   => ['name' => 'Vortex CTF Germany',   'host' => '104.243.39.28',  'port' => 5578, 'logTz' => 'UTC'],
            'vortex-singapore' => ['name' => 'Vortex CTF Singapore', 'host' => '51.79.163.179',  'port' => 5573, 'logTz' => 'UTC'],
            'vortex-uk'        => ['name' => 'Vortex CTF UK',        'host' => '54.37.245.45',   'port' => 5625, 'logTz' => 'UTC'],
            // FROZEN CUBE servers (Kayque; logs over SFTP, see process_logs.sh), both log in UTC
            'frozen-ny'        => ['name' => 'FROZEN CUBE New York',  'host' => '66.135.13.20',   'port' => 28763, 'logTz' => 'UTC'],
            'frozen-sp'        => ['name' => 'FROZEN CUBE São Paulo', 'host' => '216.238.120.84', 'port' => 28763, 'logTz' => 'UTC'],
            // FTB Brasil (their collector pushes the log to /upload, see App\Service\LogUpload
            // and fetch_upload_logs.sh). logTz: to be confirmed by their admin
            'ftb-brasil'       => ['name' => 'FTB Brasil CTF',        'host' => '84.75.130.143',  'port' => 2312,  'logTz' => 'UTC'],
            // clan match / inter servers: own sidebar box on /live ('live' => false)
            // keys from the old domain shooty.me (logos, Inter Games history hang on them)
            'shooty-1111'    => ['name' => 'zzgang EU 1111',     'host' => 'zzgang.ac',    'port' => 1111, 'live' => false],
            'shooty-us-1111' => ['name' => 'zzgang US 1111',     'host' => 'us.zzgang.ac', 'port' => 1111, 'live' => false],
            'pioac-5000'     => ['name' => 'pioac 5000',         'host' => 'pioac.eu',     'port' => 5000, 'live' => false],
            'pioac-6000'     => ['name' => 'pioac 6000',         'host' => 'pioac.eu',     'port' => 6000, 'live' => false],
            'mys-1111'       => ['name' => 'MyS 1111',           'host' => 'mysick.org',   'port' => 1111, 'live' => false],
            'mys-2222'       => ['name' => 'MyS 2222',           'host' => 'mysick.org',   'port' => 2222, 'live' => false],
            'mys-3333'       => ['name' => 'MyS 3333',           'host' => 'mysick.org',   'port' => 3333, 'live' => false],
            'xrd-5000'       => ['name' => 'xrd',                'host' => 'xrd.me',       'port' => 5000, 'live' => false],
        ],

        /*
         * Servers that push their logs to /upload (App\Service\LogUpload):
         * server key => SHA-256 of that server's token. Set in app_local.php;
         * make a pair with `bin/cake upload_token <server>`.
         */
        'upload' => [],

        /*
         * Other public servers for "Elsewhere in AssaultCube" on /live
         * (AcMasterServerService). With `servers` set, this fixed list is used
         * and the master server is never asked (it banned the webhost's IP on
         * 2026-10-20). "ip:port" = game port, taken from the in-game server
         * browser; ours are skipped automatically.
         */
        'master' => [
            'servers' => [
                '51.255.205.197:28763', // GEMA Kingdom
                '51.79.163.179:5573', // Vortex CTF Singapore
                '54.37.245.45:5625', // Vortex CTF United Kingdom
                '104.243.39.28:5578', // Vortex CTF Germany
                '69.169.106.218:5625', // Vortex CTF USA West
                '64.20.59.2:5680', // Vortex CTF USA East
                '109.104.155.33:5533', // Vortex CTF Brazil
                '82.26.157.199:28763', // hugo.pro Paris
                '51.178.81.68:28763', '51.178.81.68:28765', // [ESP]AC France CTF
                '195.16.229.94:28763', // Christians AssaultCube-Server
                '72.220.101.201:28763', // kk_gamertime USA
                '95.217.62.206:28763', // futa.tips
                '158.179.216.203:28763', // EXILUS
                '47.17.34.216:28763', // ASS PUNISHERS, Inc.
                '82.67.199.14:28763', // WINCORHQ France
            ],
        ],

        /*
         * Discord "live" message (bin/cake discord_live): one webhook message
         * that is posted once and then edited in place on every run.
         *  - webhook  : full Discord webhook URL – keep it in app_local.php / env, never commit it
         *  - servers  : keys of Ladder.servers to include (in this order)
         *  - site     : absolute URL of the ladder, used for the embed links (null = no link)
         *  - state    : file that remembers the id of the message we keep editing
         */
        /*
         * Player ids of the site admins (set in app_local.php): visitor stats,
         * contact-form messages and the sender of achievement messages (first
         * one). Admin pages also require the admin's current IP.
         */
        'admins' => [],

        // "the last 100": ranking window in games (also shown on the front page)
        'maxGamesToRank' => 100,

        'discord' => [
            'webhook' => env('DISCORD_LIVE_WEBHOOK'),
            'servers' => ['acka-custom', 'acka-nostalgic', 'acka-assault', 'acka-europa', 'chobbz-banana', 'chobbz-potato', 'barry-b',
                'vortex-usa-west', 'vortex-usa-east', 'vortex-brazil', 'vortex-germany', 'vortex-singapore', 'vortex-uk',
                'frozen-ny', 'frozen-sp', 'ftb-brasil'],
            'site' => env('APP_FULL_BASE_URL', 'https://cubeladder.ovh'),
            'state' => TMP . 'discord_live.json',
            // "on air": only servers somebody plays on are shown (empty and
            // offline ones are just counted); false lists every server
            'on_air' => true,
            /*
             * Post a NEW message (edits never make a sound) when a server
             * reaches `threshold` players coming from below it, at most once
             * per `cooldown` seconds per server. `mention` is prepended and
             * may ping a role: '<@&ROLE_ID>' (or '@here'); null = no ping.
             * threshold 0 disables the notifications.
             */
            'notify' => [
                'threshold' => 4,
                'cooldown' => 1800,
                'mention' => null,
                // join notices are deleted again after this many seconds,
                // keeping the channel clean (0 = keep them forever) - and
                // right away once no server has threshold+ players anymore,
                // so the channel shows as read again
                'ttl' => 900,
            ],

            /*
             * Additional channels. Every feed inherits all settings above
             * and overrides what it needs – at least `webhook` (its own
             * channel) and usually `servers`. A feed without a webhook is
             * skipped. State files are kept apart automatically. 'like' =>
             * another feed's key takes that feed's settings instead.
             */
            'feeds' => [
                // second channel with the same ladder servers as the default feed
                'cubeladder' => [
                    'webhook' => env('DISCORD_CUBELADDER_WEBHOOK'),
                ],
                'mys' => [
                    'webhook' => env('DISCORD_MYS_WEBHOOK'),
                    'servers' => ['shooty-1111', 'shooty-us-1111', 'pioac-5000', 'pioac-6000', 'mys-1111', 'mys-2222', 'mys-3333'],
                    'title' => 'Inter matches – live servers',
                    'brand' => 'Inter matches',
                    // the Inter Games page (/competitive): its gold, the title, a line in the box and a button link there
                    'accent' => 0xFCD34D,
                    'url' => '/competitive',
                    'links' => [
                        ['label' => 'Inter Matches Ladder', 'path' => '/competitive', 'emoji' => '🏆', 'text' => 'Inter Matches Ladder'],
                    ],
                    // "Watch live" in every server box: /live with that server picked
                    'watch_link' => true,
                    'intro' => 'Mixed and clan matches, **2 vs 2, 3 vs 3** and up. Games that start with even teams and run their full 15 minutes count for the Inter Matches Ladder.',
                    // inter: spectators are people waiting for a mix – name them
                    'show_spectators' => true,
                    // a box only for servers being played on; every server's status as a line in the top box
                    'on_air' => true,
                    'status_list' => true,
                ],
                // the same posts as 'mys' in one more channel ('like')
                'competitive' => [
                    'webhook' => env('DISCORD_COMPETITIVE_WEBHOOK'),
                    'like' => 'mys',
                ],
            ],

            // cubeLadder Discord server: its widget (online members) on the
            // front page and /about – "Server Widget" must be enabled in Discord
            'guild' => '1558032547034963988',

            // results channel: bin/cake discord_results after every log import
            'results' => [
                'webhook' => env('DISCORD_RESULTS_WEBHOOK'),
                // only games with at least this many players (3+ minutes played)
                'minPlayers' => 6,
            ],

            // achievements channel: weekly achievements (CalculateAchievements) and
            // new Gold+ milestones (CalculateMilestones)
            'achievements' => [
                'webhook' => env('DISCORD_ACHIEVEMENTS_WEBHOOK'),
            ],

            // #hall-of-fame channel: bin/cake discord_hof after every import
            // (Hall of Fame changes); without it they go to the achievements channel
            'hof' => [
                'webhook' => env('DISCORD_HOF_WEBHOOK'),
            ],

            // welcome channel: bin/cake discord_welcome (posted once, re-run edits it)
            'welcome' => [
                'webhook' => env('DISCORD_WELCOME_WEBHOOK'),
            ],

            // updates channel: bin/cake discord_update, by hand (a changelog entry, silent)
            'updates' => [
                'webhook' => env('DISCORD_UPDATES_WEBHOOK'),
            ],
        ],
    ],
];
