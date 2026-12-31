<?php

namespace App\Command;

use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:security:create-super-admin', description: 'Create or promote a local account to super administrator.')]
final class CreateSuperAdminCommand extends Command
{
    private const ROLE_CODE = 'super_admin';
    private const ROLE_NAME = 'Super Administrator';
    private const PERMISSIONS = [
        'dashboard.read',
        'catalog.read', 'catalog.manage', 'content.read', 'content.manage',
        'customers.read', 'customers.manage', 'contact.read', 'contact.manage', 'reviews.read', 'reviews.manage', 'media.read', 'media.manage', 'orders.read', 'orders.manage',
        'permissions.read', 'permissions.manage', 'roles.read', 'roles.manage',
        'coupons.read', 'coupons.manage',
        'newsletter.read', 'newsletter.manage',
        'commerce_settings.read', 'commerce_settings.manage',
        'users.assign_roles',
        'activity.read',
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly PermissionRepository $permissions,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$input->isInteractive()) {
            throw new InvalidArgumentException('Run this command interactively so credentials are not passed as command arguments.');
        }

        $email = $io->ask('Super administrator email', null, static function (?string $value): string {
            $email = mb_strtolower(trim((string) $value));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
                throw new InvalidArgumentException('Enter a valid email address (maximum 190 characters).');
            }
            return $email;
        });

        $user = $this->users->findOneBy(['email' => $email]);
        $isNew = $user === null;
        if ($isNew) {
            $user = new User($email);
            $user->setEmailVerifiedAt(new \DateTimeImmutable());
            $passwordQuestion = new Question('Super administrator password (input hidden)');
            $passwordQuestion->setHidden(true);
            $passwordQuestion->setHiddenFallback(false);
            $password = $io->askQuestion($passwordQuestion);
            $confirmationQuestion = new Question('Confirm password (input hidden)');
            $confirmationQuestion->setHidden(true);
            $confirmationQuestion->setHiddenFallback(false);
            $confirmation = $io->askQuestion($confirmationQuestion);
            if (!is_string($password) || strlen($password) < 14 || !hash_equals($password, (string) $confirmation)) {
                $io->error('The password must contain at least 14 characters and both entries must match.');
                return Command::FAILURE;
            }
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        }

        $role = $this->roles->findOneBy(['code' => self::ROLE_CODE]) ?? new Role(self::ROLE_CODE, self::ROLE_NAME);
        $role->setActive(true);
        foreach (self::PERMISSIONS as $code) {
            [$module, $action] = explode('.', $code, 2);
            $permission = $this->permissions->findByModuleAndAction($module, $action)
                ?? new Permission($module, $action, sprintf('%s: %s', ucfirst($module), ucfirst($action)));
            $permission->setActive(true);
            $role->addPermission($permission);
            $this->entityManager->persist($permission);
        }

        $user->setActive(true)->addRole($role);
        $this->entityManager->persist($role);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success(sprintf('%s account %s with role "%s".', $isNew ? 'Created' : 'Promoted', $email, self::ROLE_NAME));
        if (!$isNew) {
            $io->note('The existing password was not changed.');
        }
        $io->note('The permission set covers current administration modules; extend this command when new protected modules are added.');

        return Command::SUCCESS;
    }
}
