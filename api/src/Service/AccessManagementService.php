<?php

namespace App\Service;

use App\Dto\CreateRoleInput;
use App\Dto\SetUserRolesInput;
use App\Dto\UpdateRoleInput;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Exception\AccessManagementException;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use App\Repository\UserRepository;
use App\Security\AccessAreas;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Roles and team members. Every change runs under one lock and obeys the same rules: nobody gives
 * a right they do not have, touches a role stronger than theirs, or removes their own team access,
 * and one active administrator able to manage the team always remains.
 */
final class AccessManagementService
{
    public function __construct(
        private readonly PermissionRepository $permissions,
        private readonly RoleRepository $roles,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function listPermissions(int $page, int $size): array
    {
        return [
            'items' => array_map(static fn (Permission $permission): array => [
                'id' => $permission->getId(),
                'module' => $permission->getModule(),
                'action' => $permission->getAction(),
                'code' => $permission->getCode(),
                'label' => $permission->getLabel(),
                'active' => $permission->isActive(),
            ], $this->permissions->findPage($page, $size)),
            'total' => $this->permissions->countAll(),
        ];
    }

    /** @return array{items: list<array<string, mixed>>} Sections with the levels this person may give. */
    public function listAreas(User $actor): array
    {
        $usable = array_intersect($this->permissions->findActiveCodes(), $actor->getActivePermissionCodes());
        $items = [];
        foreach (AccessAreas::AREAS as $area => $levels) {
            $items[] = [
                'area' => $area,
                'levels' => [AccessAreas::NONE, ...array_keys($levels)],
                'grantable' => [AccessAreas::NONE, ...array_keys(array_filter($levels, static fn (array $codes): bool => array_diff($codes, $usable) === []))],
            ];
        }

        return ['items' => $items];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function listRoles(User $actor, int $page, int $size): array
    {
        $roles = $this->roles->findPage($page, $size);
        $ids = array_map(static fn (Role $role): string => $role->getId(), $roles);
        $this->roles->loadPermissionsForRoles($ids);
        $members = $this->roles->countMembers($ids);

        return [
            'items' => array_map(fn (Role $role): array => $this->serializeRole($role, $actor, $members[$role->getId()] ?? 0), $roles),
            'total' => $this->roles->countAll(),
        ];
    }

    /** @return array<string, mixed>|null The role with its members and their other roles. */
    public function getRole(User $actor, string $id): ?array
    {
        $role = $this->roles->find($id);
        if ($role === null) {
            return null;
        }

        $members = $this->users->findByRole($id);

        return $this->serializeRole($role, $actor, count($members)) + [
            'members' => array_map(static fn (User $member): array => [
                'id' => $member->getId(),
                'email' => $member->getEmail(),
                'active' => $member->isActive(),
                'otherRoles' => array_values(array_map(
                    static fn (Role $other): array => ['id' => $other->getId(), 'name' => $other->getName(), 'active' => $other->isActive()],
                    array_filter($member->getAssignedRoles()->toArray(), static fn (Role $other): bool => $other->getId() !== $id),
                )),
            ], $members),
        ];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function listTeamMembers(int $page, int $size): array
    {
        return [
            'items' => array_map($this->serializeMember(...), $this->users->findTeamPage($page, $size)),
            'total' => $this->users->countTeamMembers(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function getTeamMember(string $userId): ?array
    {
        $user = $this->users->findWithRolesById($userId);

        return $user === null || $user->getAssignedRoles()->isEmpty() ? null : $this->serializeMember($user);
    }

    /** @return array<string, mixed>|null */
    public function findAccountByEmail(string $email): ?array
    {
        $user = $this->users->findWithRolesByEmail($email);

        return $user === null ? null : $this->serializeMember($user);
    }

    public function createRole(User $actor, CreateRoleInput $input): string
    {
        return $this->change($actor, 'roles.manage', function (User $actor, array $held) use ($input): string {
            $role = new Role('custom-'.bin2hex(random_bytes(8)), trim($input->name));
            $this->applyAccess($role, $input->access);
            $this->assertWithin($held, $role, 'right_not_held', 'You cannot give a right that you do not have.');
            $this->entityManager->persist($role);

            return $role->getId();
        });
    }

    public function updateRole(User $actor, string $id, UpdateRoleInput $input): bool
    {
        return $this->change($actor, 'roles.manage', function (User $actor, array $held) use ($id, $input): bool {
            $role = $this->roles->find($id);
            if ($role === null) {
                return false;
            }
            $this->assertWithin($held, $role, 'role_stronger', 'This role has rights that you do not have. You cannot change it.');
            if ($input->version !== $this->roleVersion($role)) {
                throw new AccessManagementException('changed_meanwhile', 'Somebody changed this role in the meantime. Reload it and try again.', 409);
            }

            $role->setName(trim($input->name))->setActive($input->active);
            $this->applyAccess($role, $input->access);
            $this->assertWithin($held, $role, 'right_not_held', 'You cannot give a right that you do not have.');

            return true;
        });
    }

    /** Adds one existing account to a role; its other roles are kept. */
    public function addMember(User $actor, string $roleId, string $email): bool
    {
        return $this->change($actor, 'users.assign_roles', function (User $actor, array $held) use ($roleId, $email): bool {
            $role = $this->roles->find($roleId);
            if ($role === null) {
                return false;
            }
            $user = $this->users->findWithRolesByEmail($email)
                ?? throw new AccessManagementException('account_not_found', 'No account uses this email address.', 404);
            if ($user->getAssignedRoles()->contains($role)) {
                throw new AccessManagementException('already_member', 'This account already has this role.', 409);
            }
            $this->assertAssignable($held, $role);
            $user->addRole($role);

            return true;
        });
    }

    /** Removes one role from an account; its other roles are kept. */
    public function removeMember(User $actor, string $roleId, string $userId): bool
    {
        return $this->change($actor, 'users.assign_roles', function (User $actor, array $held) use ($roleId, $userId): bool {
            $role = $this->roles->find($roleId);
            $user = $this->users->findWithRolesById($userId);
            if ($role === null || $user === null || !$user->getAssignedRoles()->contains($role)) {
                return false;
            }
            $this->assertWithin($held, $role, 'role_stronger', 'This role has rights that you do not have. You cannot change it.');
            $user->removeRole($role);

            return true;
        });
    }

    /** @return array<string, mixed>|null */
    public function replaceUserRoles(User $actor, string $userId, SetUserRolesInput $input): ?array
    {
        return $this->change($actor, 'users.assign_roles', function (User $actor, array $held) use ($userId, $input): ?array {
            $user = $this->users->findWithRolesById($userId);
            if ($user === null) {
                return null;
            }
            if ($input->version !== $this->memberVersion($user)) {
                throw new AccessManagementException('changed_meanwhile', 'Somebody changed the roles of this account in the meantime. Reload it and try again.', 409);
            }

            $wanted = $this->roles->findByIds(array_values(array_unique($input->roleIds)));
            if (count($wanted) !== count(array_unique($input->roleIds))) {
                throw new AccessManagementException('unknown_role', 'One or more roles do not exist.', 422);
            }
            foreach ($wanted as $role) {
                if (!$user->getAssignedRoles()->contains($role)) {
                    $this->assertAssignable($held, $role);
                    $user->addRole($role);
                }
            }
            foreach ($user->getAssignedRoles()->toArray() as $role) {
                if (!in_array($role, $wanted, true)) {
                    $this->assertWithin($held, $role, 'role_stronger', 'This role has rights that you do not have. You cannot change it.');
                    $user->removeRole($role);
                }
            }

            return $this->serializeMember($user);
        });
    }

    /** Turns an account on or off without letting a customer manager lock an administrator out. */
    public function setAccountActive(User $actor, string $userId, bool $active): ?User
    {
        return $this->change($actor, 'customers.manage', function (User $actor, array $held) use ($userId, $active): ?User {
            $user = $this->users->findWithRolesById($userId);
            if ($user === null || $user->isActive() === $active) {
                return $user;
            }
            if ($user === $actor) {
                throw new AccessManagementException('own_account', 'You cannot deactivate your own account.', 409);
            }
            foreach ($user->getAssignedRoles() as $role) {
                $this->assertWithin($held, $role, 'account_stronger', 'This account has administration rights that you do not have. You cannot change it.');
            }

            return $user->setActive($active);
        });
    }

    /**
     * Applies one change at a time: two people removing each other's access must not both succeed.
     *
     * @template T
     * @param callable(User, list<string>): T $work receives the account and the rights it held before the change
     * @return T
     */
    private function change(User $actor, string $permission, callable $work): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $connection->fetchFirstColumn('SELECT id FROM user_role ORDER BY id FOR UPDATE');
            // What was read before the lock may be out of date.
            $this->entityManager->clear();
            $actor = $this->users->findWithRolesById($actor->getId());
            if ($actor === null || !$actor->hasPermission($permission)) {
                throw new AccessManagementException('access_denied', 'Your access has changed. You can no longer do this.', 403);
            }
            // Fixed now: changing one's own role must not widen what one may give.
            $held = $actor->getActivePermissionCodes();
            $hadAdministrator = $this->users->countActiveWithPermissions(AccessAreas::codes(AccessAreas::TEAM, AccessAreas::MANAGE)) > 0;

            $result = $work($actor, $held);

            if (array_diff(array_intersect(AccessAreas::allCodes(AccessAreas::TEAM), $held), $actor->getActivePermissionCodes()) !== []) {
                throw new AccessManagementException('own_access', 'You cannot remove your own access to team management. Ask another administrator.', 409);
            }
            $this->entityManager->flush();
            if ($hadAdministrator && $this->users->countActiveWithPermissions(AccessAreas::codes(AccessAreas::TEAM, AccessAreas::MANAGE)) === 0) {
                throw new AccessManagementException('last_administrator', 'At least one active administrator must be able to manage the team.', 409);
            }
            $connection->commit();

            return $result;
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();
            throw $exception;
        }
    }

    /** @return list<string> Useful rights of a role, whether it is switched on or not. */
    private function roleCodes(Role $role): array
    {
        return AccessAreas::known(array_values(array_map(
            static fn (Permission $permission): string => $permission->getCode(),
            array_filter($role->getPermissions()->toArray(), static fn (Permission $permission): bool => $permission->isActive()),
        )));
    }

    /** @param list<string> $held */
    private function isWithin(array $held, Role $role): bool
    {
        return array_diff($this->roleCodes($role), $held) === [];
    }

    /** @param list<string> $held */
    private function assertWithin(array $held, Role $role, string $code, string $message): void
    {
        if (!$this->isWithin($held, $role)) {
            throw new AccessManagementException($code, $message, 403);
        }
    }

    /** @param list<string> $held */
    private function assertAssignable(array $held, Role $role): void
    {
        if (!$role->isActive()) {
            throw new AccessManagementException('inactive_role', 'This role is switched off. Switch it on before giving it to somebody.', 422);
        }
        $this->assertWithin($held, $role, 'right_not_held', 'You cannot give a right that you do not have.');
    }

    /** Only the sections whose level changes are rewritten; any other right of the role is kept. @param array<string, string> $access */
    private function applyAccess(Role $role, array $access): void
    {
        $current = AccessAreas::levels($this->roleCodes($role));
        foreach ($access as $area => $level) {
            if (!isset(AccessAreas::AREAS[$area]) || !is_string($level) || ($level !== AccessAreas::NONE && !isset(AccessAreas::AREAS[$area][$level]))) {
                throw new AccessManagementException('invalid_access', 'This access level does not exist.', 422);
            }
            if ($level === $current[$area]) {
                continue;
            }

            $codes = AccessAreas::codes($area, $level);
            foreach ($role->getPermissions()->toArray() as $permission) {
                if (in_array($permission->getCode(), AccessAreas::allCodes($area), true) && !in_array($permission->getCode(), $codes, true)) {
                    $role->removePermission($permission);
                }
            }
            foreach ($codes as $code) {
                $permission = $this->permissions->findByModuleAndAction(...explode('.', $code, 2));
                if ($permission === null || !$permission->isActive()) {
                    throw new AccessManagementException('right_unavailable', 'This access is not available on this shop.', 422);
                }
                $role->addPermission($permission);
            }
        }
    }

    /** @return array<string, mixed> */
    private function serializeRole(Role $role, User $actor, int $memberCount): array
    {
        $codes = $this->roleCodes($role);

        return [
            'id' => $role->getId(),
            'name' => $role->getName(),
            'active' => $role->isActive(),
            'memberCount' => $memberCount,
            'access' => AccessAreas::levels($codes),
            'partial' => AccessAreas::partial($codes),
            'editable' => $this->isWithin($actor->getActivePermissionCodes(), $role),
            'version' => $this->roleVersion($role),
        ];
    }

    /** @return array<string, mixed> */
    private function serializeMember(User $user): array
    {
        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'active' => $user->isActive(),
            'roles' => array_values(array_map(
                static fn (Role $role): array => ['id' => $role->getId(), 'name' => $role->getName(), 'active' => $role->isActive()],
                $user->getAssignedRoles()->toArray(),
            )),
            'version' => $this->memberVersion($user),
        ];
    }

    private function roleVersion(Role $role): string
    {
        $codes = array_map(static fn (Permission $permission): string => $permission->getCode(), $role->getPermissions()->toArray());
        sort($codes);

        return sha1(json_encode([$role->getName(), $role->isActive(), $codes], JSON_THROW_ON_ERROR));
    }

    private function memberVersion(User $user): string
    {
        $ids = array_map(static fn (Role $role): string => $role->getId(), $user->getAssignedRoles()->toArray());
        sort($ids);

        return sha1(implode(',', $ids));
    }
}
