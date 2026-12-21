<?php

namespace App\Controller\Admin;

use App\Entity\Backup;
use App\Entity\BackupConfiguration;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Override;
use Symfony\Component\Workflow\Registry;

/**
 * @extends AbstractCrudController<Backup>
 */
class BackupCrudController extends AbstractCrudController
{
    public function __construct(private readonly Registry $workflowRegistry)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Backup::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle('index', 'backups')
            ->setPageTitle('new', 'New sauvegardes')
            ->setPageTitle('detail', static fn (Backup $backup) => (string) $backup)
            ->setPageTitle('edit', static fn (Backup $backup) => \sprintf('Edit <b>%s</b>', $backup))

            ->overrideTemplate('crud/detail', 'admin/backup/detail.html.twig')

            ->setSearchFields(['backupConfiguration.name', 'backupConfiguration.type', 'currentPlace'])
        ;
    }

    #[Override]
    public function configureActions(Actions $actions): Actions
    {
        $startBackup = Action::new('startBackup', 'Start backup', 'fa fa-play')
            ->linkToRoute('app_backup_executebackupstart')
            ->createAsGlobalAction()
            ->setCssClass('btn btn-primary')
        ;

        return $actions
            ->disable(Action::NEW)
            ->add(Crud::PAGE_INDEX, $startBackup)
        ;
    }

    #[Override]
    public function configureFilters(Filters $filters): Filters
    {
        $places = array_keys($this->workflowRegistry->get(new Backup())->getDefinition()->getPlaces());

        return $filters
            ->add('backupConfiguration')
            ->add(
                ChoiceFilter::new('currentPlace', 'Status')
                    ->setChoices(array_combine($places, $places))
            )
        ;
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        return [
            AssociationField::new('backupConfiguration')
                ->setLabel('Scheduling')
                ->hideOnForm(),
            ChoiceField::new('backupConfiguration.type')
                ->setChoices(static function () {
                    $return = [];
                    foreach (BackupConfiguration::getAvailableTypes() as $type) {
                        $return[$type] = $type;
                    }

                    return $return;
                })
                ->hideOnForm(),
            ChoiceField::new('currentPlace')
                ->setChoices($this->workflowRegistry->get(new Backup())->getDefinition()->getPlaces())
                ->setTemplatePath('admin/fields/currentPlace.html.twig'),
            IntegerField::new('size')
                ->setLabel('Backup size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnForm(),
            IntegerField::new('resticSize')
                ->setLabel('Restic snapshot size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnForm(),
            IntegerField::new('resticDedupSize')
                ->setLabel('Restic snapshot deduplicated size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnIndex()
                ->hideOnForm(),
            IntegerField::new('resticTotalSize')
                ->setLabel('Restic total size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnIndex()
                ->hideOnForm(),
            IntegerField::new('resticTotalDedupSize')
                ->setLabel('Restic total deduplicated size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnIndex()
                ->hideOnForm(),
            IntegerField::new('kopiaSize')
                ->setLabel('Kopia snapshot size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnForm(),
            IntegerField::new('kopiaTotalSize')
                ->setLabel('Kopia total size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnIndex()
                ->hideOnForm(),
            IntegerField::new('kopiaTotalDedupSize')
                ->setLabel('Kopia total deduplicated size')
                ->setTemplatePath('admin/fields/humanizedFilesize.html.twig')
                ->hideOnIndex()
                ->hideOnForm(),
            AssociationField::new('logs')->hideOnForm(),
            DateTimeField::new('createdAt')->hideOnForm(),
            DateTimeField::new('updatedAt')->hideOnForm(),
        ];
    }
}
