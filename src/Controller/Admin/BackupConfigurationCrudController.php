<?php

namespace App\Controller\Admin;

use App\Entity\BackupConfiguration;
use App\Entity\Storage;
use Doctrine\Persistence\ManagerRegistry;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Override;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * @extends AbstractCrudController<BackupConfiguration>
 */
class BackupConfigurationCrudController extends AbstractCrudController
{
    public function __construct(private readonly AdminUrlGenerator $adminUrlGenerator, private readonly ManagerRegistry $managerRegistry)
    {
    }

    public static function getEntityFqcn(): string
    {
        return BackupConfiguration::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle('index', 'backup schedulings')
            ->setPageTitle('new', 'New backup scheduling')
            ->setPageTitle('detail', static fn (BackupConfiguration $backupConfiguration) => (string) $backupConfiguration)
            ->setPageTitle('edit', static fn (BackupConfiguration $backupConfiguration) => \sprintf('Edit <b>%s</b>', $backupConfiguration))

            ->overrideTemplate('crud/detail', 'admin/backup_configuration/detail.html.twig')
        ;
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $copyEntity = Action::new('copyEntity', 'Duplicate')
            ->linkToCrudAction('copyEntity');

        return $actions
            ->add(Crud::PAGE_DETAIL, $copyEntity)
            ->add(Crud::PAGE_EDIT, $copyEntity)
            ->add(Crud::PAGE_INDEX, $copyEntity)
        ;
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        return [
            FormField::addFieldset('General configuration')
                ->setIcon('fas fa-cogs'),

            TextField::new('name'),
            ChoiceField::new('type')->setChoices(static function () {
                $return = [];
                foreach (BackupConfiguration::getAvailableTypes() as $type) {
                    $return[$type] = $type;
                }

                return $return;
            }),
            ChoiceField::new('periodicity')->setChoices(static function () {
                $return = [];
                foreach (BackupConfiguration::getAvailablePeriodicity() as $periodicity) {
                    $return[$periodicity] = $periodicity;
                }

                return $return;
            }),
            BooleanField::new('enabled'),
            $this->forRetention(IntegerField::new('keepDaily'))
                ->hideOnIndex()
                ->setHelp(\sprintf('%s<br />%s',
                    'Restic: how many time do we keep daily backups (keep at least 7)',
                    'Rclone: how many time do we keep deleted or overwritten files (keep at least 180)',
                )),
            $this->forRetention(IntegerField::new('keepWeekly'))
                ->hideOnIndex(),

            IntegerField::new('notBefore')
                ->hideOnIndex()
                ->setHelp('Schedule after this hour'),

            IntegerField::new('notifyEvery')
                ->setHelp('When error occured, notify every X runs. Use 0 to notifications'),

            DateTimeField::new('createdAt')->hideOnForm()->hideOnIndex(),
            DateTimeField::new('updatedAt')->hideOnForm()->hideOnIndex(),

            FormField::addFieldset('Backup storage')
                ->setIcon('fas fa-hdd'),

            AssociationField::new('storage'),
            TextField::new('storageSubPath')
                ->hideOnIndex()
                ->setHelp(
                    'Per-configuration sub-namespace inside the storage. Semantics depend on the storage type:<br />'
                    .'&bull; <b>Restic</b>: subdirectory appended to the repository URL (e.g. <code>daily-mysql</code>).<br />'
                    .'&bull; <b>Rclone</b>: full path including remote (e.g. <code>crypt:/backup</code>).<br />'
                    .'&bull; <b>Kopia</b>: value of <code>--prefix</code> on <code>kopia repository connect</code> (e.g. <code>kopia/namespace/</code>) &mdash; lets several configurations share a single Kopia repository on the same backend bucket; leave empty to use the prefix already encoded in the storage&apos;s connect arguments.'
                ),
            $this->forTypes(TextField::new('rcloneBackupDir'), [BackupConfiguration::TYPE_RCLONE])
                ->hideOnIndex()
                ->setHelp('Rclone backup directory. If valued, modified or deleted files will be moved to this directory instead of being deleted.'),
            $this->forTypes(TextareaField::new('rcloneConfiguration'), [BackupConfiguration::TYPE_RCLONE])
                ->hideOnIndex()
                ->setHelp('See <a href="https://rclone.org/docs/">https://rclone.org/docs/</a> and paste your configuration here. It will be appended with the storage rclone configuration.'),
            $this->forTypes(TextField::new('rcloneFlags'), [BackupConfiguration::TYPE_RCLONE])
                ->hideOnIndex()
                ->setHelp('Additional flags to pass to rclone sync command (--verbose, --ignore-errors, ...)'),
            $this->forTypes(BooleanField::new('skipRcloneCheck'), [BackupConfiguration::TYPE_RCLONE])
                ->hideOnIndex()
                ->renderAsSwitch(false)
                ->setHelp('Skip rclone check/cryptcheck during health check. Size verification (rclone size + minimum size) still runs.'),
            $this->forTypes(TextField::new('resticCheckTags'), [BackupConfiguration::TYPE_READ_RESTIC])
                ->hideOnIndex()
                ->setHelp('Filter restic snapshot with provided tags. Usefull to check specific Velero volume'),
            $this->forTypes(TextField::new('kopiaCheckTags'), [BackupConfiguration::TYPE_READ_KOPIA])
                ->hideOnIndex()
                ->setHelp(
                    'Filter kopia snapshots by tag.<br />'
                    .'Format: one or more <code>key:value</code> pairs separated by spaces.<br />'
                    .'Examples:<br />'
                    .'<code>workload:db</code> &mdash; single tag<br />'
                    .'<code>workload:db env:prod</code> &mdash; multiple tags (AND filter; snapshot must carry every listed pair)<br />'
                    .'Leave empty to monitor all snapshots in the repository.'
                ),

            $this->forTypes(AssociationField::new('kubeconfig'), [BackupConfiguration::TYPE_KUBECONFIG])
                ->setRequired(false)
                ->hideOnIndex()
                ->setHelp('kubeconfig to backup or to execute remote command'),

            $this->forTypes(TextField::new('kubeNamespace'), [BackupConfiguration::TYPE_KUBECONFIG])
                ->hideOnIndex()
                ->setHelp('Kubeconfig namespace'),

            $this->forTypes(TextField::new('kubeResource'), [BackupConfiguration::TYPE_KUBECONFIG])
                ->hideOnIndex()
                ->setHelp('Kubeconfig resource (pod/nginx, deployment/back, ...)'),

            FormField::addFieldset('Backup source')
                ->hideOnIndex()
                ->setIcon('fas fa-server'),

            TextField::new('lastBackup')
                ->setTemplatePath('admin/fields/backupBadge.html.twig')
                ->onlyOnIndex(),

            $this->forTypes(AssociationField::new('osInstance'), [BackupConfiguration::TYPE_OS_INSTANCE])
                ->hideOnIndex()
                ->setHelp('Openstack Instance to backup'),

            $this->forTypes(AssociationField::new('host'), [
                BackupConfiguration::TYPE_POSTGRESQL,
                BackupConfiguration::TYPE_MYSQL,
                BackupConfiguration::TYPE_SQL_SERVER,
                BackupConfiguration::TYPE_SSH_RESTIC,
                BackupConfiguration::TYPE_SSHFS,
                BackupConfiguration::TYPE_SSH_CMD,
                BackupConfiguration::TYPE_SFTP,
            ])
                ->setRequired(false)
                ->hideOnIndex()
                ->setHelp('Host to backup or to execute remote command'),

            $this->forTypes(TextField::new('dumpCommand'), [
                BackupConfiguration::TYPE_POSTGRESQL,
                BackupConfiguration::TYPE_MYSQL,
                BackupConfiguration::TYPE_SQL_SERVER,
                BackupConfiguration::TYPE_SSHFS,
                BackupConfiguration::TYPE_SSH_CMD,
                BackupConfiguration::TYPE_KUBECONFIG,
            ])
                ->hideOnIndex()
                ->addCssClass('blur-input')
                ->setHelp('MySQL/PostgreSQL dump command, or SSHFS options'),

            $this->forTypes(TextField::new('remoteCleanCommand'), [BackupConfiguration::TYPE_SSH_CMD])
                ->hideOnIndex()
                ->addCssClass('blur-input')
                ->setHelp('Command to clean the remote host after backup'),

            $this->forTypes(TextField::new('stdErrIgnore'), [BackupConfiguration::TYPE_RCLONE])
                ->hideOnIndex()
                ->setHelp('Regex to ignore errors in stderr. If all lines are ignored, the backup will be considered as successful'),

            $this->forTypes(TextField::new('customExtension'), [
                BackupConfiguration::TYPE_OS_INSTANCE,
                BackupConfiguration::TYPE_POSTGRESQL,
                BackupConfiguration::TYPE_MYSQL,
                BackupConfiguration::TYPE_SQL_SERVER,
                BackupConfiguration::TYPE_SSH_CMD,
                BackupConfiguration::TYPE_KUBECONFIG,
            ])
                ->hideOnIndex()
                ->setHelp('Suffix the backup with custom extension'),

            $this->forTypes(TextField::new('remotePath'), [
                BackupConfiguration::TYPE_SSH_RESTIC,
                BackupConfiguration::TYPE_SSHFS,
                BackupConfiguration::TYPE_SFTP,
                BackupConfiguration::TYPE_RCLONE,
            ])
                ->hideOnIndex()
                ->setHelp('Folder to backup'),

            $this->forTypes(IntegerField::new('minimumBackupSize'), BackupConfiguration::getAvailableTypes())
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnIndex()
                ->setHelp('Minimal size of the backup (in bytes)'),
        ];
    }

    /**
     * Restricts a field to the backup types that read it: the form shows it only for those
     * types (see assets/admin-app.js) and the detail page hides it for the others.
     *
     * @template T of AssociationField|BooleanField|IntegerField|TextareaField|TextField
     *
     * @param T            $field
     * @param list<string> $types
     *
     * @return T
     */
    private function forTypes(AssociationField|BooleanField|IntegerField|TextareaField|TextField $field, array $types): AssociationField|BooleanField|IntegerField|TextareaField|TextField
    {
        $field->addCssClass(\sprintf('backupConfigurationType-field %s', implode(' ', $types)));

        $configuration = $this->getDisplayedConfiguration();
        if ($configuration instanceof BackupConfiguration && !\in_array($configuration->getType(), $types, true)) {
            $field->hideOnDetail();
        }

        return $field;
    }

    /**
     * Retention is applied by the restic (forget) and rclone (backup dir cleanup) storages;
     * kopia retention is configured server-side, so the detail page hides it there.
     */
    private function forRetention(IntegerField $field): IntegerField
    {
        $storage = $this->getDisplayedConfiguration()?->getStorage();
        if ($storage instanceof Storage && $storage->isKopia()) {
            $field->hideOnDetail();
        }

        return $field;
    }

    /**
     * The configuration shown on the detail page; null on the other pages, where the
     * instance is either absent (index) or still being filled in (new, edit).
     */
    private function getDisplayedConfiguration(): ?BackupConfiguration
    {
        $context = $this->getContext();
        if (Crud::PAGE_DETAIL !== $context?->getCrud()?->getCurrentPage()) {
            return null;
        }

        $instance = $context->getEntity()->getInstance();

        return $instance instanceof BackupConfiguration ? $instance : null;
    }

    /**
     * @param AdminContext<BackupConfiguration> $adminContext
     */
    #[AdminRoute(path: '/{entityId}/copy_entity', name: 'copy_entity')]
    public function copyEntity(AdminContext $adminContext): RedirectResponse
    {
        /** @var BackupConfiguration */
        $backupConfiguration = $adminContext->getEntity()->getInstance();
        $newBackupConfiguration = clone $backupConfiguration;

        $newBackupConfiguration->setName(\sprintf('Copy %s', $newBackupConfiguration->getName()));
        $newBackupConfiguration->setSlug(null);
        $newBackupConfiguration->setEnabled(false);

        $entityManager = $this->managerRegistry->getManagerForClass(self::getEntityFqcn());
        $entityManager->persist($newBackupConfiguration);
        $entityManager->flush();

        $url = $this->adminUrlGenerator
            ->setController(self::class)
            ->setAction(Action::EDIT)
            ->setEntityId($newBackupConfiguration->getId())
            ->generateUrl();

        return new RedirectResponse($url);
    }
}
