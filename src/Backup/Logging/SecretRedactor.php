<?php

namespace App\Backup\Logging;

final class SecretRedactor
{
    public const string MASK = '***';
    public const string REDACTION_FAILED = '[message withheld: secret masking failed (%s)]';

    private const int MIN_KNOWN_SECRET_LENGTH = 4;

    private const string SECRET_NAME = '[\w-]*(?:pass|pwd|secret|token|key|credential)[\w-]*';
    private const string VALUE = '(\'[^\']*\'|"[^"]*"|[^\s\'"&;,]+)';

    private const string JSON_SECRET_PAIR = '/("'.self::SECRET_NAME.'"\s*:\s*)"(?:[^"\\\\]|\\\\.)*"/i';
    private const string SECRET_ASSIGNMENT = '/\b('.self::SECRET_NAME.')='.self::VALUE.'/i';
    private const string SECRET_LONG_OPTION = '/(--(?!no-)'.self::SECRET_NAME.')\s+(?!-)'.self::VALUE.'/i';
    private const string MYSQL_GLUED_PASSWORD = '/(?<=\s)-p(?=[^\s-])'.self::VALUE.'/';
    private const string SQLCMD_PASSWORD = '/(?<=\s)-P\s+'.self::VALUE.'/';
    private const string URL_CREDENTIALS = '#(\b[a-z][a-z0-9+.-]*://[^:/@\s]+:)[^@\s/]+@#i';

    private const array PATTERNS = [
        self::JSON_SECRET_PAIR => '$1"'.self::MASK.'"',
        self::SECRET_ASSIGNMENT => '$1='.self::MASK,
        self::SECRET_LONG_OPTION => '$1 '.self::MASK,
        self::MYSQL_GLUED_PASSWORD => '-p'.self::MASK,
        self::SQLCMD_PASSWORD => '-P '.self::MASK,
        self::URL_CREDENTIALS => '$1'.self::MASK.'@',
    ];

    /**
     * @param iterable<?string> $knownSecrets
     */
    public function redact(string $text, iterable $knownSecrets = []): string
    {
        $text = str_replace($this->needles($knownSecrets), self::MASK, $text);

        $redacted = preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);

        return $redacted ?? \sprintf(self::REDACTION_FAILED, preg_last_error_msg());
    }

    /**
     * @param iterable<?string> $knownSecrets
     *
     * @return list<string>
     */
    private function needles(iterable $knownSecrets): array
    {
        $needles = [];
        foreach ($knownSecrets as $secret) {
            if (null === $secret || mb_strlen($secret) < self::MIN_KNOWN_SECRET_LENGTH) {
                continue;
            }
            $needles[$secret] = true;
            $needles[$this->jsonEncodedForm($secret)] = true;
        }

        return $this->longestFirst(array_map(strval(...), array_keys($needles)));
    }

    private function jsonEncodedForm(string $secret): string
    {
        return substr((string) json_encode($secret), 1, -1);
    }

    /**
     * @param list<string> $needles
     *
     * @return list<string>
     */
    private function longestFirst(array $needles): array
    {
        usort($needles, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        return $needles;
    }
}
