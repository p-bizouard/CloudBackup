<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use App\Validator\BackupConfigurationTypeRclone;
use App\Validator\BackupConfigurationTypeRcloneValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<BackupConfigurationTypeRcloneValidator>
 */
final class BackupConfigurationTypeRcloneValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): ConstraintValidatorInterface
    {
        return new BackupConfigurationTypeRcloneValidator();
    }

    private function configuration(string $type, ?string $storageType): BackupConfiguration
    {
        $backupConfiguration = new BackupConfiguration()->setType($type);
        if (null !== $storageType) {
            $backupConfiguration->setStorage(new Storage()->setType($storageType));
        }

        return $backupConfiguration;
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function validProvider(): iterable
    {
        yield 'rclone on rclone storage' => [BackupConfiguration::TYPE_RCLONE, Storage::TYPE_RCLONE];
        yield 'mysql on restic storage' => [BackupConfiguration::TYPE_MYSQL, Storage::TYPE_RESTIC];
        yield 'sftp without storage' => [BackupConfiguration::TYPE_SFTP, null];
    }

    #[DataProvider('validProvider')]
    public function testValidCombinations(string $type, ?string $storageType): void
    {
        $this->validator->validate($this->configuration($type, $storageType), new BackupConfigurationTypeRclone());

        $this->assertNoViolation();
    }

    public function testRcloneTypeRequiresRcloneStorage(): void
    {
        $backupConfigurationTypeRclone = new BackupConfigurationTypeRclone();

        $this->validator->validate($this->configuration(BackupConfiguration::TYPE_RCLONE, Storage::TYPE_RESTIC), $backupConfigurationTypeRclone);

        $this->buildViolation($backupConfigurationTypeRclone->rcloneStorageMandatoryIfrcloneType)->atPath('property.path.storage')->assertRaised();
    }

    public function testRcloneTypeWithoutStorageRequiresRcloneStorage(): void
    {
        $backupConfigurationTypeRclone = new BackupConfigurationTypeRclone();

        $this->validator->validate($this->configuration(BackupConfiguration::TYPE_RCLONE, null), $backupConfigurationTypeRclone);

        $this->buildViolation($backupConfigurationTypeRclone->rcloneStorageMandatoryIfrcloneType)->atPath('property.path.storage')->assertRaised();
    }

    public function testRcloneStorageRequiresRcloneType(): void
    {
        $backupConfigurationTypeRclone = new BackupConfigurationTypeRclone();

        $this->validator->validate($this->configuration(BackupConfiguration::TYPE_SFTP, Storage::TYPE_RCLONE), $backupConfigurationTypeRclone);

        $this->buildViolation($backupConfigurationTypeRclone->rcloneTypeMandatoryIfrcloneStorage)->atPath('property.path.type')->assertRaised();
    }

    public function testRejectsAnythingButABackupConfiguration(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(new stdClass(), new BackupConfigurationTypeRclone());
    }

    public function testRejectsForeignConstraints(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(new BackupConfiguration(), new NotNull());
    }

    public function testConstraintTargetsTheClass(): void
    {
        $this->assertSame(Constraint::CLASS_CONSTRAINT, new BackupConfigurationTypeRclone()->getTargets());
    }
}
