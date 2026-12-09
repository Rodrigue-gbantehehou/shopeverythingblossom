<?php

namespace App\Service;

use App\Dto\CreatePermissionInput;
use App\Dto\CreateRoleInput;
use App\Dto\UpdatePermissionInput;
use App\Dto\UpdateRoleInput;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Exception\AccessManagementException;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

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
            'items' => array_map($this->serializePermission(...), $this->permissions->findPage($page, $size)),
            'total' => $this->permissions->countAll(),
        ];
    }

    public function createPermission(CreatePermissionInput $input): Permission
    {
        if ($this->permissions->findByModuleAndAction($input->module, $input->action) !== null) {
            throw new AccessManagementException('permission_already_exists', 'This module/action permission already exists.', 409);
        }

        $permission = new Permission($input->module, $input->action, trim($input->label));
        $this->entityManager->persist($permission);
        $this->entityManager->flush();
        return $permission;
    }

    public function updatePermission(string $id, UpdatePermissionInput $input): ?Permission
    {
        $permission = $this->permissions->find($id);
        if ($permission === null) {
            return null;
        }

        $permission->setLabel(trim($input->label))->setActive($input->active);
        $this->entityManager->flush();
        return $permission;
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function listRoles(int $page, int $size): array
    {
        $roles = $this->roles->findPage($page, $size);
        $this->roles->loadPermissionsForRoles(array_map(static fn (Role $role): string => $role->getId(), $roles));

        return [
            'items' => array_map($this->serializeRole(...), $roles),
            'total' => $this->roles->countAll(),
        ];
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function listTeamMembers(int $page, int $size): array
    {
        $users = $this->users->findTeamPage($page, $size);

        return [
            'items' => array_map(static fn (User $user): array => [
                'id' => $user->getId(),
                'email' => $user->getEmail(),
                'active' => $user->isActive(),
                'roles' => array_map(static fn (Role $role): array => [
                    'id' => $role->getId(),
                    'code' => $role->getCode(),
                    'name' => $role->getName(),
                    'active' => $role->isActive(),
                ], $user->getAssignedRoles()->toArray()),
            ], $users),
            'total' => $this->users->countTeamMembers(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function getTeamMember(string $userId): ?array
    {
        $user = $this->users->findWithRolesById($userId);
        if ($user === null || $user->getAssignedRoles()->isEmpty()) {
            return null;
        }

        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'active' => $user->isActive(),
            'roles' => array_map(static fn (Role $role): array => [
                'id' => $role->getId(),
                'code' => $role->getCode(),
                'name' => $role->getName(),
                'active' => $role->isActive(),
            ], $user->getAssignedRoles()->toArray()),
        ];
    }

    /** @return array<string, mixed>|null */
    public function getRole(string $id): ?array
    {
        $role = $this->roles->find($id);
        if ($role === null) {
            return null;
        }

        $this->roles->loadPermissionsForRoles([$id]);
        return $this->serializeRole($role);
    }

    public function createRole(CreateRoleInput $input): Role
    {
        if ($this->roles->findOneBy(['code' => $input->code]) !== null) {
            throw new AccessManagementException('role_code_already_exists', 'This role code already exists.', 409);
        }

        $permissions = $this->resolveActivePermissions($input->permissionIds);
        $role = new Role($input->code, trim($input->name));
        $role->replacePermissions($permissions);
        $this->entityManager->persist($role);
        $this->entityManager->flush();
        return $role;
    }

    public function updateRole(string $id, UpdateRoleInput $input): ?Role
    {
        $role = $this->roles->find($id);
        if ($role === null) {
            return null;
        }

        $permissions = $this->resolveActivePermissions($input->permissionIds);
        $this->entityManager->wrapInTransaction(function () use ($role, $input, $permissions): void {
            $role->setName(trim($input->name))
                ->setActive($input->active)
                ->replacePermissions($permissions);
        });
        return $role;
    }

    /** @param list<string> $roleIds @return array<string, mixed>|null */
    public function replaceUserRoles(string $userId, array $roleIds): ?array
    {
        $user = $this->users->findWithRolesById($userId);
        if ($user === null) {
            return null;
        }

        $uniqueIds = array_values(array_unique($roleIds));
        $roles = $this->roles->findByIds($uniqueIds);
        if (count($roles) !== count($uniqueIds)) {
            throw new AccessManagementException('unknown_role', 'One or more role IDs do not exist.', 422);
        }
        foreach ($roles as $role) {
            if (!$role->isActive()) {
                throw new AccessManagementException('inactive_role', 'Inactive roles cannot be assigned.', 422);
            }
        }

        $this->entityManager->wrapInTransaction(function () use ($user, $roles): void {
            $user->replaceRoles($roles);
        });

        return [
            'id' => $user->getId(),
            'roles' => array_map(static fn (Role $role): array => [
                'id' => $role->getId(),
                'code' => $role->getCode(),
                'name' => $role->getName(),
            ], $roles),
        ];
    }

    /** @return array{id: string, email: string, roles: list<string>}|null */
    public function findUserRoleAssignmentByEmail(string $email): ?array
    {
        $user = $this->users->findWithRolesByEmail($email);
        if ($user === null) {
            return null;
        }

        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'roles' => array_map(static fn (Role $role): string => $role->getId(), $user->getAssignedRoles()->toArray()),
        ];
    }

    /** @return array<string, mixed> */
    public function serializePermission(Permission $permission): array
    {
        return [
            'id' => $permission->getId(),
            'module' => $permission->getModule(),
            'action' => $permission->getAction(),
            'code' => $permission->getCode(),
            'label' => $permission->getLabel(),
            'active' => $permission->isActive(),
        ];
    }

    /** @return array<string, mixed> */
    public function serializeRole(Role $role): array
    {
        $permissions = array_map($this->serializePermission(...), $role->getPermissions()->toArray());
        usort($permissions, static fn (array $left, array $right): int => $left['code'] <=> $right['code']);

        return [
            'id' => $role->getId(),
            'code' => $role->getCode(),
            'name' => $role->getName(),
            'active' => $role->isActive(),
            'permissions' => $permissions,
        ];
    }

    /** @param list<string> $ids @return list<Permission> */
    private function resolveActivePermissions(array $ids): array
    {
        $uniqueIds = array_values(array_unique($ids));
        $permissions = $this->permissions->findByIds($uniqueIds);
        if (count($permissions) !== count($uniqueIds)) {
            throw new AccessManagementException('unknown_permission', 'One or more permission IDs do not exist.', 422);
        }
        foreach ($permissions as $permission) {
            if (!$permission->isActive()) {
                throw new AccessManagementException('inactive_permission', 'Inactive permissions cannot be assigned.', 422);
            }
        }

        return $permissions;
    }
}
