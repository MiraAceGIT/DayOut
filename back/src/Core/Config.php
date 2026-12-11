<?php
declare(strict_types=1);

namespace App\Core;

use App\Core\Http\IpRange;
use App\Core\Log\Level;
use DateTimeZone;
use RuntimeException;

final class Config
{
    /**
     * @param array<int, string> $corsOrigins
     * @param list<string> $trustedProxies
     */
    public function __construct(
        public readonly bool $debug = false,
        public readonly string $timezone = 'UTC',
        public readonly string $dbHost = '127.0.0.1',
        public readonly int $dbPort = 3306,
        public readonly string $dbName = 'dayout',
        public readonly string $dbUser = 'root',
        public readonly string $dbPassword = '',
        public readonly array $corsOrigins = [],
        public readonly Level $logLevel = Level::Info,
        public readonly string $logPath = '',
        public readonly int $logRetentionDays = 30,
        public readonly int $auditRetentionDays = self::AUDIT_RETENTION_DEFAULT,
        public readonly bool $docsEnabled = false,
        public readonly string $frontUrl = 'http://localhost:5500',
        public readonly bool $mailDemo = false,
        public readonly string $appEnv = self::ENV_DEV,
        public readonly array $trustedProxies = [],
        public readonly int $rateLimitRegistrations = 5,
        public readonly int $rateLimitRegistrationAttempts = 30,
        public readonly int $rateLimitEmailVerifications = 30,
        public readonly string $rateLimitSecret = self::DEV_RATE_LIMIT_SECRET,
        public readonly int $rateLimitPublicSearch = 300,
        public readonly ?string $healthToken = null,
        public readonly string $cachePath = '',
        public readonly string $osrmUrl = self::OSRM_URL_DEFAULT,
        public readonly ?string $idfmApiKey = null,
        public readonly int $rateLimitRoutes = 60,
        public readonly string $primUrl = self::PRIM_URL_DEFAULT,
        public readonly int $rateLimitLoginFailuresPerAccount = 5,
        public readonly int $rateLimitLoginFailuresPerClient = 30,
        public readonly int $rateLimitCheckInFailures = 60,
        public readonly int $sessionTtlHours = 8,
        public readonly int $sessionIdleMinutes = 30,
        public readonly string $uploadPath = '',
        public readonly ?string $mailDsn = null,
        public readonly string $mailFrom = self::MAIL_FROM_DEFAULT,
    ) {
    }

    public const ENV_DEV = 'dev';

    public const ENV_PROD = 'prod';

    public const DEV_RATE_LIMIT_SECRET = 'dev-only-rate-limit-secret-not-for-production';

    public const AUDIT_RETENTION_DEFAULT = 90;

    public const SECRET_MIN_LENGTH = 32;

    public const OSRM_URL_DEFAULT = 'https://routing.openstreetmap.de';

    public const PRIM_URL_DEFAULT = 'https://prim.iledefrance-mobilites.fr/marketplace/v2/navitia';

    public const MAIL_FROM_DEFAULT = 'DayOut <no-reply@dayout.localhost>';

    public function isProduction(): bool
    {
        return $this->appEnv === self::ENV_PROD;
    }

    public static function fromEnv(string $appRoot): self
    {
        $missing = array_filter(
            ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER'],
            static fn (string $key): bool => self::env($key) === null
        );
        if ($missing !== []) {
            throw new RuntimeException('Missing environment variable(s): ' . implode(', ', $missing));
        }

        $logLevel = self::env('LOG_LEVEL') ?? 'info';
        $timezone = self::env('APP_TIMEZONE') ?? 'UTC';
        $appEnv = self::env('APP_ENV') ?? self::ENV_DEV;
        if (!in_array($appEnv, [self::ENV_DEV, self::ENV_PROD], true)) {
            throw new RuntimeException("APP_ENV must be dev or prod, got '$appEnv'");
        }
        if ($appEnv === self::ENV_PROD && self::bool('MAIL_DEMO', false)) {
            throw new RuntimeException('MAIL_DEMO=true is forbidden when APP_ENV=prod');
        }
        $rateLimitSecret = self::env('RATE_LIMIT_SECRET') ?? self::DEV_RATE_LIMIT_SECRET;
        if ($appEnv === self::ENV_PROD
            && (strlen($rateLimitSecret) < self::SECRET_MIN_LENGTH || $rateLimitSecret === self::DEV_RATE_LIMIT_SECRET)) {
            throw new RuntimeException('RATE_LIMIT_SECRET must be set (at least ' . self::SECRET_MIN_LENGTH . ' characters) when APP_ENV=prod');
        }
        $healthToken = self::env('HEALTH_TOKEN');
        if ($appEnv === self::ENV_PROD) {
            self::assertProductionSafe($healthToken);
        }
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new RuntimeException("Invalid APP_TIMEZONE: $timezone");
        }

        return new self(
            debug: self::bool('APP_DEBUG', false),
            timezone: $timezone,
            dbHost: (string) self::env('DB_HOST'),
            dbPort: self::positiveInt('DB_PORT', 3306),
            dbName: (string) self::env('DB_NAME'),
            dbUser: (string) self::env('DB_USER'),
            dbPassword: (string) getenv('DB_PASSWORD'),
            corsOrigins: array_values(array_filter(array_map('trim', explode(',', self::env('CORS_ORIGIN') ?? '')))),
            logLevel: Level::tryFrom(strtolower($logLevel))
                ?? throw new RuntimeException("Invalid LOG_LEVEL: $logLevel"),
            logPath: self::path($appRoot, self::env('LOG_PATH') ?? 'storage/logs'),
            logRetentionDays: self::positiveInt('LOG_RETENTION_DAYS', 30),
            auditRetentionDays: self::positiveInt('AUDIT_RETENTION_DAYS', self::AUDIT_RETENTION_DEFAULT),
            docsEnabled: self::bool('DOCS_ENABLED', false),
            frontUrl: self::httpUrl('FRONT_URL', 'http://localhost:5500'),
            mailDemo: self::bool('MAIL_DEMO', false),
            appEnv: $appEnv,
            trustedProxies: self::ipRanges('TRUSTED_PROXIES'),
            rateLimitRegistrations: self::positiveInt('RATE_LIMIT_REGISTRATIONS_PER_HOUR', 5),
            rateLimitRegistrationAttempts: self::positiveInt('RATE_LIMIT_REGISTRATION_ATTEMPTS_PER_HOUR', 30),
            rateLimitEmailVerifications: self::positiveInt('RATE_LIMIT_EMAIL_VERIFICATIONS_PER_HOUR', 30),
            rateLimitSecret: $rateLimitSecret,
            rateLimitPublicSearch: self::positiveInt('RATE_LIMIT_PUBLIC_SEARCH_PER_HOUR', 300),
            healthToken: $healthToken,
            cachePath: self::path($appRoot, self::env('CACHE_PATH') ?? 'storage/cache'),
            osrmUrl: self::httpUrl('OSRM_URL', self::OSRM_URL_DEFAULT),
            idfmApiKey: self::env('IDFM_API_KEY'),
            rateLimitRoutes: self::positiveInt('RATE_LIMIT_ROUTES_PER_HOUR', 60),
            primUrl: self::httpUrl('PRIM_URL', self::PRIM_URL_DEFAULT),
            rateLimitLoginFailuresPerAccount: self::positiveInt('RATE_LIMIT_LOGIN_FAILURES_PER_ACCOUNT', 5),
            rateLimitLoginFailuresPerClient: self::positiveInt('RATE_LIMIT_LOGIN_FAILURES_PER_CLIENT', 30),
            rateLimitCheckInFailures: self::positiveInt('RATE_LIMIT_CHECK_IN_FAILURES_PER_15_MIN', 60),
            sessionTtlHours: self::positiveInt('SESSION_TTL_HOURS', 8),
            sessionIdleMinutes: self::positiveInt('SESSION_IDLE_MINUTES', 30),
            uploadPath: self::path($appRoot, self::env('UPLOAD_PATH') ?? 'public/uploads/events'),
            mailDsn: self::env('MAIL_DSN'),
            mailFrom: self::mailFrom(),
        );
    }

    private static function assertProductionSafe(?string $healthToken): void
    {
        if (strtolower((string) self::env('DB_USER')) === 'root') {
            throw new RuntimeException('DB_USER=root is forbidden when APP_ENV=prod (use a dedicated account)');
        }
        if ((string) getenv('DB_PASSWORD') === '') {
            throw new RuntimeException('DB_PASSWORD must be set when APP_ENV=prod');
        }
        if (self::bool('DOCS_ENABLED', false)) {
            throw new RuntimeException('DOCS_ENABLED=true is forbidden when APP_ENV=prod');
        }
        if (strtolower((string) parse_url(self::env('FRONT_URL') ?? '', PHP_URL_SCHEME)) !== 'https') {
            throw new RuntimeException('FRONT_URL must be an https URL when APP_ENV=prod');
        }
        foreach (array_filter(array_map('trim', explode(',', self::env('CORS_ORIGIN') ?? ''))) as $origin) {
            if (strtolower((string) parse_url($origin, PHP_URL_SCHEME)) !== 'https') {
                throw new RuntimeException("CORS_ORIGIN must only list https origins when APP_ENV=prod, got '$origin'");
            }
        }
        foreach (['OSRM_URL' => self::OSRM_URL_DEFAULT, 'PRIM_URL' => self::PRIM_URL_DEFAULT] as $key => $default) {
            if (strtolower((string) parse_url(self::env($key) ?? $default, PHP_URL_SCHEME)) !== 'https') {
                throw new RuntimeException("$key must be an https URL when APP_ENV=prod");
            }
        }
        if (self::env('IDFM_API_KEY') === null) {
            throw new RuntimeException('IDFM_API_KEY must be set when APP_ENV=prod (public transport routes)');
        }
        if (self::env('MAIL_DSN') === null) {
            throw new RuntimeException('MAIL_DSN must be set when APP_ENV=prod (otherwise no mail is ever sent)');
        }
        if (self::env('MAIL_FROM') === null) {
            throw new RuntimeException('MAIL_FROM must be set when APP_ENV=prod (sender of a domain you own)');
        }
        if ($healthToken !== null && strlen($healthToken) < self::SECRET_MIN_LENGTH) {
            throw new RuntimeException('HEALTH_TOKEN must be at least ' . self::SECRET_MIN_LENGTH . ' characters when APP_ENV=prod');
        }
    }

    /** « Nom <adresse> » ou « adresse ». */
    private static function mailFrom(): string
    {
        $from = self::env('MAIL_FROM') ?? self::MAIL_FROM_DEFAULT;
        $address = preg_match('/<([^<>]+)>\s*$/', $from, $match) === 1 ? $match[1] : $from;
        if (filter_var(trim($address), FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n]/', $from) === 1) {
            throw new RuntimeException("MAIL_FROM must be an address or 'Name <address>', got '$from'");
        }
        return $from;
    }

    private static function httpUrl(string $key, string $default): string
    {
        $raw = self::env($key) ?? $default;
        $scheme = strtolower((string) parse_url($raw, PHP_URL_SCHEME));
        if (filter_var($raw, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException("$key must be an http(s) URL, got '$raw'");
        }
        return rtrim($raw, '/');
    }

    /** @return list<string> */
    private static function ipRanges(string $key): array
    {
        $ranges = array_values(array_filter(array_map('trim', explode(',', self::env($key) ?? ''))));
        foreach ($ranges as $range) {
            if (!IpRange::isValid($range)) {
                throw new RuntimeException("$key must list IP addresses or CIDR ranges, got '$range'");
            }
        }
        return $ranges;
    }

    private static function env(string $key): ?string
    {
        $value = getenv($key);
        return $value === false || trim($value) === '' ? null : trim($value);
    }

    private static function positiveInt(string $key, int $default): int
    {
        $raw = self::env($key);
        if ($raw === null) {
            return $default;
        }
        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($value === false) {
            throw new RuntimeException("$key must be a positive integer, got '$raw'");
        }
        return $value;
    }

    private static function bool(string $key, bool $default): bool
    {
        $raw = self::env($key);
        if ($raw === null) {
            return $default;
        }
        return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            ?? throw new RuntimeException("$key must be a boolean (true/false), got '$raw'");
    }

    private static function path(string $appRoot, string $path): string
    {
        $path = rtrim($path, '/\\');
        if (str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1) {
            return $path;
        }
        return $appRoot . '/' . $path;
    }
}
