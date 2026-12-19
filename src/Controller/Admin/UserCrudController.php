<?php

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Override;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractCrudController<User>
 */
class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    #[Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setPageTitle('index', 'Users list')
            ->setPageTitle('new', 'New user')
            ->setPageTitle('detail', fn (User $user) => (string) $user)
            ->setPageTitle('edit', fn (User $user) => \sprintf('Edit <b>%s</b>', $user->getEmail()))
        ;
    }

    #[Override]
    public function configureFields(string $pageName): iterable
    {
        $return = [EmailField::new('email')];

        if ('' === $this->getParameter('cas_base_url')) {
            $isNew = Crud::PAGE_NEW === $pageName;
            $return[] = TextField::new('plainPassword')
                ->onlyOnForms()
                ->setRequired($isNew)
                ->setFormTypeOption('constraints', $isNew ? [new NotBlank()] : [])
                ->addCssClass('blur-input');
        }

        return $return;
    }

    #[Override]
    public function createEntity(string $entityFqcn): User
    {
        $user = new User();
        $user->setRoles(['ROLE_ADMIN']);

        return $user;
    }

    /**
     * Without a local password field (CAS mode), the user signs in through CAS only:
     * store the hash of a random secret so the NOT NULL column is filled and no
     * form login can succeed for this account.
     *
     * @param User $entityInstance
     */
    #[Override]
    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ('' === (string) $entityInstance->getPassword()) {
            $entityInstance->setPassword($this->passwordHasher->hashPassword($entityInstance, bin2hex(random_bytes(32))));
        }

        parent::persistEntity($entityManager, $entityInstance);
    }
}
