<?php

namespace App\Controller\Admin;

use App\Entity\BackupConfiguration;
use App\Repository\BackupConfigurationRepository;
use App\Service\Inventory\InventoryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Override;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Yaml\Yaml;

#[AdminDashboard(routePath: '/', routeName: 'admin_dashboard')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly BackupConfigurationRepository $backupConfigurationRepository,
        private readonly InventoryBuilder $inventoryBuilder,
        private readonly NormalizerInterface $normalizer,
    ) {
    }

    #[Override]
    public function index(): Response
    {
        $backupConfigurations = $this->backupConfigurationRepository->findEnabledWithLatestBackupOnly();

        return $this->render('admin/dashboard.html.twig', [
            'backupConfigurationTypes' => BackupConfiguration::getAvailableTypes(),
            'backupConfigurations' => $backupConfigurations,
            'inventoryDump' => Yaml::dump(
                $this->normalizer->normalize($this->inventoryBuilder->build($backupConfigurations)),
                6,
                2,
            ),
        ]);
    }

    #[Override]
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Backups manager');
    }

    #[Override]
    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDefaultSort(['id' => 'DESC'])
        ;
    }

    #[Override]
    public function configureAssets(): Assets
    {
        $assets = parent::configureAssets();

        return $assets
            ->addWebpackEncoreEntry('admin-app')
        ;
    }

    #[Override]
    public function configureActions(): Actions
    {
        $actions = parent::configureActions();

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_EDIT, Action::INDEX)
            ->remove(Crud::PAGE_EDIT, Action::SAVE_AND_CONTINUE)
        ;
    }

    #[Override]
    public function configureMenuItems(): iterable
    {
        yield MenuItem::linktoDashboard('Dashboard', 'fa fa-home');

        yield MenuItem::section('Configuration');
        yield MenuItem::linkTo(UserCrudController::class, 'Users', 'fas fa-users');
        yield MenuItem::linkTo(OSProjectCrudController::class, 'Openstack projects', 'fas fa-folder-open');
        yield MenuItem::linkTo(StorageCrudController::class, 'Storages', 'fas fa-hdd');
        yield MenuItem::linkTo(LogCrudController::class, 'Logs', 'fas fa-volume-up');
        yield MenuItem::linkTo(ApiClientCrudController::class, 'API clients', 'fas fa-key');

        yield MenuItem::section('Sources');
        yield MenuItem::linkTo(OSInstanceCrudController::class, 'Openstack instances', 'fas fa-cloud');
        yield MenuItem::linkTo(HostCrudController::class, 'SSH hosts', 'fas fa-server');
        yield MenuItem::linkTo(KubeconfigCrudController::class, 'Kubeconfigs', 'far fa-life-ring');

        yield MenuItem::section('Backups');
        yield MenuItem::linkTo(BackupConfigurationCrudController::class, 'Schedulings', 'fas fa-cogs');
        yield MenuItem::linkTo(BackupCrudController::class, 'Backups', 'fas fa-save');
    }
}
