<?php

namespace App\Backup\Logging;

/**
 * Masks credentials in a log message before it is stored, sent to the PSR logger or emailed.
 *
 * Two passes: the secrets the configuration is known to hold are replaced wherever they appear
 * (stderr included), then patterns catch the ones typed into free text such as a dump command.
 */
final class SecretRedactor
{
    public const string MASK = '***';

    /** Shorter known secrets are skipped: replacing them would mangle unrelated text. */
    private const int MIN_KNOWN_SECRET_LENGTH = 4;

    private const string VALUE = '(\'[^\']*\'|"[^"]*"|[^\s\'"&;,]+)';

    /** @var array<string, string> */
    private const array PATTERNS = [
        // JSON pair whose key names a secret: "SSHPASS": "value"
        '/("[^"]*(?:pass|pwd|secret|token|credential|access_key)[^"]*"\s*:\s*)"(?:[^"\\\\]|\\\\.)*"/i' => '$1"'.self::MASK.'"',
        // Assignment whose name holds a secret: PGPASSWORD='x', MYSQL_PWD=x, --password=x, Password=x;
        '/\b([\w-]*(?:pass(?:word)?|pwd|secret|token)[\w-]*)='.self::VALUE.'/i' => '$1='.self::MASK,
        // Long option followed by its value: --password x
        '/(--[\w-]*pass(?:word)?[\w-]*)\s+'.self::VALUE.'/i' => '$1 '.self::MASK,
        // MySQL password glued to its short option: -psecret
        '/(?<=\s)-p(?=[^\s-])'.self::VALUE.'/' => '-p'.self::MASK,
        // sqlcmd password option: -P secret
        '/(?<=\s)-P\s+'.self::VALUE.'/' => '-P '.self::MASK,
        // Credentials inside a URL: scheme://user:secret@host
        '#(\b[a-z][a-z0-9+.-]*://[^:/@\s]+:)[^@\s/]+@#i' => '$1'.self::MASK.'@',
    ];

    /**
     * @param iterable<?string> $knownSecrets
     */
    public function redact(string $text, iterable $knownSecrets = []): string
    {
        $text = $this->redactKnownSecrets($text, $knownSecrets);

        return (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
    }

    /**
     * @param iterable<?string> $knownSecrets
     */
    private function redactKnownSecrets(string $text, iterable $knownSecrets): string
    {
        $needles = [];
        foreach ($knownSecrets as $secret) {
            if (null === $secret || mb_strlen($secret) < self::MIN_KNOWN_SECRET_LENGTH) {
                continue;
            }
            $needles[$secret] = true;
            // The same secret as it appears once JSON-encoded, e.g. in formatted command parameters.
            $needles[substr((string) json_encode($secret), 1, -1)] = true;
        }

        $needles = array_map(strval(...), array_keys($needles));
        // Longest first, so a secret containing another one is masked whole.
        usort($needles, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        return str_replace($needles, self::MASK, $text);
    }
}
