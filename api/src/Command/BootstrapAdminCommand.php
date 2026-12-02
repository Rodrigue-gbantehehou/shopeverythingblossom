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

#[AsCommand(
    name: 'app:security:bootstrap-admin',
    description: 'Create the first administrator account through a local interactive setup.',
)]
final class BootstrapAdminCommand extends Command
{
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
            throw new InvalidArgumentException('This bootstrap command must be run interactively so credentials are not passed as command arguments.');
        }

        if ($this->users->count([]) > 0) {
            $io->error('The bootstrap command is only available before the first user has been created.');
            return Command::FAILURE;
        }

        $email = $io->ask('Administrator email', null, static function (?string $value): string {
            $email = mb_strtolower(trim((string) $value));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
                throw new InvalidArgumentException('Enter a valid email address (maximum 190 characters).');
            }
            return $email;
        });

        $roleCode = $io->ask('Initial role code', null, static function (?string $value): string {
            $code = trim((string) $value);
            if (!preg_match('/^[a-z][a-z0-9_.-]{1,79}$/', $code)) {
                throw new InvalidArgumentException('Use 2–80 lowercase letters, digits, dots, underscores or dashes; start with a letter.');
            }
            return $code;
        });

        $roleName = $io->ask('Initial role display name', null, static function (?string $value): string {
            $name = trim((string) $value);
            if ($name === '' || mb_strlen($name) > 120) {
                throw new InvalidArgumentException('The role name must contain 1–120 characters.');
            }
            return $name;
        });

        $permissionCodes = $io->ask('Initial permissions (module.action; include dashboard.read for the administration dashboard, plus roles.read, roles.manage, permissions.read, permissions.manage, users.assign_roles, catalog.read and catalog.manage as needed)', null, static function (?string $value): array {
            $codes = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $value)))));
            foreach ($codes as $code) {
                if (!preg_match('/^[a-z][a-z0-9_-]{0,79}\.[a-z][a-z0-9_-]{0,79}$/', $code)) {
                    throw new InvalidArgumentException(sprintf('Invalid permission "%s"; use module.action.', $code));
                }
            }
            if ($codes === []) {
                throw new InvalidArgumentException('At least one permission is required for the initial administrator.');
            }
            return $codes;
        });

        $passwordQuestion = new Question('Administrator password (input hidden)');
        $passwordQuestion->setHidden(true);
        $passwordQuestion->setHiddenFallback(false);
        $password = $io->askQuestion($passwordQuestion);
        $confirmationQuestion = new Question('Confirm administrator password (input hidden)');
        $confirmationQuestion->setHidden(true);
        $confirmationQuestion->setHiddenFallback(false);
        $confirmation = $io->askQuestion($confirmationQuestion);
        if (!is_string($password) || strlen($password) < 14 || !hash_equals($password, (string) $confirmation)) {
            $io->error('The password must contain at least 14 characters and both entries must match.');
            return Command::FAILURE;
        }

        if ($this->roles->findOneBy(['code' => $roleCode]) !== null) {
            $io->error('That role code already exists; run the bootstrap with a different role code.');
            return Command::FAILURE;
        }

        $user = new User($email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $user->setEmailVerifiedAt(new \DateTimeImmutable());
        $role = new Role($roleCode, $roleName);
        $user->addRole($role);

        foreach ($permissionCodes as $code) {
            [$module, $action] = explode('.', $code, 2);
            $permission = $this->permissions->findByModuleAndAction($module, $action)
                ?? new Permission($module, $action, sprintf('%s: %s', ucfirst($module), ucfirst($action)));
            if (!$permission->isActive()) {
                $io->error(sprintf('Permission "%s" exists but is inactive; it must be enabled before bootstrap.', $code));
                return Command::FAILURE;
            }
            $role->addPermission($permission);
            $this->entityManager->persist($permission);
        }

        $this->entityManager->persist($user);
        $this->entityManager->persist($role);
        $this->entityManager->flush();

        $io->success(sprintf('Initial account %s was created with role "%s".', $email, $roleName));
        $io->note('Keep the selected permission set and credentials in your organization’s secure password manager.');

        return Command::SUCCESS;
    }
}
