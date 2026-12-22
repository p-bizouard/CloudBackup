<?php

declare(strict_types=1);

namespace App\Tests\Backup\Logging;

use App\Backup\Logging\SecretRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecretRedactorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function freeTextProvider(): iterable
    {
        yield 'postgres password in a dump command' => [
            "PGPASSWORD='s3cr3t pass' pg_dump -U cloud-bkp -h db.example.test -p 5432 app",
            'PGPASSWORD=*** pg_dump -U cloud-bkp -h db.example.test -p 5432 app',
        ];
        yield 'mysql password variable' => ['MYSQL_PWD=s3cr3t mysqldump app', 'MYSQL_PWD=*** mysqldump app'];
        yield 'mysql password glued to -p' => ["mysqldump -u root -p's3cr3t' app", 'mysqldump -u root -p*** app'];
        yield 'long option with equals' => ['mysqldump --password=s3cr3t app', 'mysqldump --password=*** app'];
        yield 'long option with space' => ['mysqldump --password s3cr3t app', 'mysqldump --password *** app'];
        yield 'sqlcmd password option' => ['sqlcmd -S db -U sa -P "s3 cr3t" -Q backup', 'sqlcmd -S db -U sa -P *** -Q backup'];
        yield 'connection string' => ['Server=db;User Id=sa;Password=s3cr3t;', 'Server=db;User Id=sa;Password=***;'];
        yield 'credentials in a url' => ['fatal: postgres://app:s3cr3t@db:5432/app refused', 'fatal: postgres://app:***@db:5432/app refused'];
        yield 'json parameter named after a secret' => [
            "{\n    \"SSHPASS\": \"s3cr\\\"3t\",\n    \"LOGIN\": \"root\"\n}",
            "{\n    \"SSHPASS\": \"***\",\n    \"LOGIN\": \"root\"\n}",
        ];
        yield 'aws secret in json' => ['{"AWS_SECRET_ACCESS_KEY": "abc/def"}', '{"AWS_SECRET_ACCESS_KEY": "***"}'];
        yield 'placeholders are left alone' => [
            'sshpass -p ${SSHPASS} ssh "${LOGIN}@${IP}" -p "${PORT}"',
            'sshpass -p ${SSHPASS} ssh "${LOGIN}@${IP}" -p "${PORT}"',
        ];
        yield 'mkdir -p is left alone' => ['mkdir -p /data/backup', 'mkdir -p /data/backup'];
        yield 'plain error is left alone' => [
            'mkdir /data/cloud-bkp/rclone: no space left on device',
            'mkdir /data/cloud-bkp/rclone: no space left on device',
        ];
    }

    #[DataProvider('freeTextProvider')]
    public function testMasksSecretsWrittenInFreeText(string $message, string $expected): void
    {
        $this->assertSame($expected, new SecretRedactor()->redact($message));
    }

    public function testMasksKnownSecretsWhereverTheyAppear(): void
    {
        $redacted = new SecretRedactor()->redact(
            'ssh: auth with hunter22 failed, key a/b"c rejected, retry hunter22',
            ['hunter22', 'a/b"c'],
        );

        $this->assertSame('ssh: auth with *** failed, key *** rejected, retry ***', $redacted);
    }

    public function testMasksKnownSecretsInTheirJsonEncodedForm(): void
    {
        $this->assertSame('{"X": "***"}', new SecretRedactor()->redact('{"X": "pa\/ss"}', ['pa/ss']));
    }

    public function testMasksTheLongerOfTwoOverlappingSecretsWhole(): void
    {
        $this->assertSame('value: ***', new SecretRedactor()->redact('value: abcdefgh', ['abcd', 'abcdefgh']));
    }

    public function testIgnoresKnownSecretsTooShortOrMissing(): void
    {
        $this->assertSame('exit 1 at abc', new SecretRedactor()->redact('exit 1 at abc', ['1', 'abc', null, '']));
    }
}
