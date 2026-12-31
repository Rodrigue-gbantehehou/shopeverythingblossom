<?php

namespace App\Tests;

use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\User;
use App\Security\AccessAreas;
use App\Tests\Support\CheckoutTestCase;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;

/** What each access level opens, and what nobody may do to the roles of the shop. */
final class AccessManagementTest extends CheckoutTestCase
{
    private const NOWHERE = '00000000-0000-4000-8000-000000000000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->em()->getConnection()->executeStatement('UPDATE user_account SET active = 0');
    }

    /** @return iterable<string, array{string, list<string>, list<array{string, string}>}> section, readings, changes */
    public static function sections(): iterable
    {
        $id = self::NOWHERE;
        yield 'dashboard' => ['dashboard', ['/dashboard'], []];
        yield 'orders' => ['orders', ['/orders', "/orders/$id/shipments"], [['POST', "/orders/$id/shipments"], ['PUT', "/shipments/$id"]]];
        yield 'catalog' => ['catalog', ['/products', '/categories'], [['POST', '/products'], ['PATCH', "/products/$id/stock"], ['POST', '/categories'], ['DELETE', "/product-images/$id"]]];
        yield 'customers' => ['customers', ['/customers'], [['PUT', "/customers/$id"]]];
        yield 'reviews' => ['reviews', ['/reviews'], [['PUT', "/reviews/$id"]]];
        yield 'messages' => ['messages', ['/contact-messages'], [['PUT', "/contact-messages/$id"]]];
        yield 'content' => ['content', ['/pages', '/faqs', '/banners'], [['POST', '/pages'], ['POST', '/faqs'], ['DELETE', "/banners/$id"]]];
        yield 'media' => ['media', ['/media'], [['POST', '/media'], ['DELETE', '/media/'.str_repeat('a', 32).'.jpg']]];
        yield 'coupons' => ['coupons', ['/coupons'], [['POST', '/coupons']]];
        yield 'newsletter' => ['newsletter', ['/newsletter/subscribers', '/newsletter/campaigns'], [['POST', '/newsletter/campaigns']]];
        yield 'settings' => ['settings', ['/commerce-settings', '/order-alerts'], [['PUT', '/order-alerts'], ['PUT', '/commerce-settings']]];
        yield 'activity' => ['activity', ['/activity', '/activity/sessions', '/activity/export'], []];
        yield 'team' => ['team', ['/roles', '/roles/areas'], [['POST', '/roles'], ['PUT', "/roles/$id"], ['PUT', "/users/$id/roles"], ['POST', "/roles/$id/members"], ['DELETE', "/roles/$id/members/$id"]]];
    }

    #[DataProvider('sections')]
    public function testEachLevelOpensWhatItSaysAndNothingElse(string $area, array $readings, array $changes): void
    {
        $everyReading = array_merge(...array_map(static fn (array $section): array => $section[1], array_values(iterator_to_array(self::sections()))));
        foreach (['none', ...array_keys(AccessAreas::AREAS[$area])] as $level) {
            [, $token] = $this->person([$area => $level]);
            foreach ($everyReading as $path) {
                $this->api($token, 'GET', $path);
                $allowed = $level !== 'none' && in_array($path, $readings, true);
                self::assertSame($allowed, $this->httpStatus() !== 403, "$area/$level GET $path gave ".$this->httpStatus());
                if ($allowed && !str_contains($path, self::NOWHERE)) {
                    self::assertSame(200, $this->httpStatus(), $path);
                }
            }
            foreach ($changes as [$method, $path]) {
                $this->api($token, $method, $path, ['unknown' => true]);
                self::assertSame($level === 'manage', $this->httpStatus() !== 403, "$area/$level $method $path gave ".$this->httpStatus());
            }
        }
    }

    public function testEveryCheckedPermissionBelongsToASection(): void
    {
        $source = implode('', array_map(file_get_contents(...), glob(dirname(__DIR__).'/src/Controller/Api/*.php')));
        preg_match_all("/IsGranted\\('permission\\.([a-z_.]+)'/", $source, $matches);
        $checked = array_values(array_diff(array_unique($matches[1]), ['permissions.read']));
        $offered = array_values(array_unique(array_merge(...array_map(AccessAreas::allCodes(...), array_keys(AccessAreas::AREAS)))));
        sort($checked);
        sort($offered);
        self::assertSame($checked, $offered);
    }

    public function testARoleIsCreatedReadAndChangedBySection(): void
    {
        [, $token] = $this->person(self::everything());
        $role = $this->api($token, 'POST', '/roles', ['name' => ' Commandes ', 'access' => ['orders' => 'manage', 'customers' => 'view']])['data'];
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Commandes', true, 0, 'manage', 'view', 'none'], [$role['name'], $role['active'], $role['memberCount'], $role['access']['orders'], $role['access']['customers'], $role['access']['catalog']]);

        $this->person([], $role['id'], 'seller@example.test');
        $role = $this->api($token, 'GET', '/roles/'.$role['id'])['data'];
        self::assertSame(['seller@example.test'], array_column($role['members'], 'email'));

        $changed = $this->api($token, 'PUT', '/roles/'.$role['id'], ['name' => 'Commandes', 'active' => true, 'access' => ['orders' => 'view'], 'version' => $role['version']])['data'];
        self::assertSame(['view', 'view'], [$changed['access']['orders'], $changed['access']['customers']], 'A section left out is unchanged.');

        $this->api($token, 'PUT', '/roles/'.$role['id'], ['name' => 'Old copy', 'active' => true, 'access' => [], 'version' => $role['version']]);
        $this->assertRefused(409, 'changed_meanwhile');
        $this->api($token, 'POST', '/roles', ['name' => 'Bad', 'access' => ['dashboard' => 'manage']]);
        $this->assertRefused(422, 'invalid_access');
    }

    public function testRightsOutsideTheChangedSectionAreKept(): void
    {
        [, $token] = $this->person(self::everything());
        $id = $this->role(['orders' => 'view'], ['orders.manage', 'content.manage', 'users.assign_role']);
        $this->em()->getConnection()->executeStatement('DELETE a FROM role_permission_assignment a INNER JOIN permission p ON p.id = a.permission_id WHERE a.role_id = ? AND p.module = ? AND p.action = ?', [$id, 'orders', 'read']);
        $role = $this->api($token, 'GET', "/roles/$id")['data'];
        self::assertSame(['none', ['orders', 'content']], [$role['access']['orders'], $role['partial']]);

        $this->api($token, 'PUT', "/roles/$id", ['name' => 'Kept', 'active' => true, 'access' => ['media' => 'view'] + $role['access'], 'version' => $role['version']]);
        self::assertResponseIsSuccessful();
        self::assertEqualsCanonicalizing(['orders.manage', 'content.manage', 'users.assign_role', 'media.read'], $this->codes($id));
    }

    public function testMembersAreAddedAndRemovedWithoutLosingTheirOtherRoles(): void
    {
        [, $token] = $this->person(self::everything());
        $orders = $this->role(['orders' => 'view']);
        $media = $this->role(['media' => 'view']);
        [$userId] = $this->person([], $media, 'twice@example.test');

        $role = $this->api($token, 'POST', "/roles/$orders/members", ['email' => ' Twice@Example.test '])['data'];
        self::assertResponseIsSuccessful();
        self::assertSame([$media], array_column($role['members'][0]['otherRoles'], 'id'));
        $this->api($token, 'POST', "/roles/$orders/members", ['email' => 'twice@example.test']);
        $this->assertRefused(409, 'already_member');
        $this->api($token, 'POST', "/roles/$orders/members", ['email' => 'nobody@example.test']);
        $this->assertRefused(404, 'account_not_found');

        self::assertSame([], $this->api($token, 'DELETE', "/roles/$orders/members/$userId")['data']['members']);
        self::assertSame([$media], $this->rolesOf($userId));

        $member = $this->api($token, 'GET', "/users/$userId")['data'];
        $this->api($token, 'PUT', "/users/$userId/roles", ['roleIds' => [$media, $orders], 'version' => $member['version']]);
        self::assertResponseIsSuccessful();
        $this->api($token, 'PUT', "/users/$userId/roles", ['roleIds' => [], 'version' => $member['version']]);
        $this->assertRefused(409, 'changed_meanwhile');
        self::assertEqualsCanonicalizing([$media, $orders], $this->rolesOf($userId));
    }

    public function testNobodyGivesARightTheyDoNotHaveOrTouchesAStrongerRole(): void
    {
        [$adminId] = $this->person(self::everything());
        $strong = $this->rolesOf($adminId)[0];
        [$managerId, $token] = $this->person(['team' => 'manage', 'orders' => 'view']);
        $own = $this->rolesOf($managerId)[0];

        $areas = array_column($this->api($token, 'GET', '/roles/areas')['data']['items'], 'grantable', 'area');
        self::assertSame([['none', 'view'], ['none'], ['none', 'view', 'manage']], [$areas['orders'], $areas['catalog'], $areas['team']]);

        $this->api($token, 'POST', '/roles', ['name' => 'Too much', 'access' => ['orders' => 'manage']]);
        $this->assertRefused(403, 'right_not_held');
        $role = $this->api($token, 'GET', "/roles/$own")['data'];
        $this->api($token, 'PUT', "/roles/$own", ['name' => 'More for me', 'active' => true, 'access' => ['customers' => 'view'], 'version' => $role['version']]);
        $this->assertRefused(403, 'right_not_held');

        $role = $this->api($token, 'GET', "/roles/$strong")['data'];
        self::assertFalse($role['editable']);
        $this->api($token, 'PUT', "/roles/$strong", ['name' => 'Weaker', 'active' => false, 'access' => [], 'version' => $role['version']]);
        $this->assertRefused(403, 'role_stronger');
        $email = $this->em()->find(User::class, $managerId)->getEmail();
        $this->api($token, 'POST', "/roles/$strong/members", ['email' => $email]);
        $this->assertRefused(403, 'right_not_held');
        $this->api($token, 'DELETE', "/roles/$strong/members/$adminId");
        $this->assertRefused(403, 'role_stronger');
        foreach ([$managerId => [$own, $strong], $adminId => []] as $userId => $roleIds) {
            $member = $this->api($token, 'GET', "/users/$userId")['data'];
            $this->api($token, 'PUT', "/users/$userId/roles", ['roleIds' => $roleIds, 'version' => $member['version']]);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame([[$own], [$strong]], [$this->rolesOf($managerId), $this->rolesOf($adminId)]);
    }

    public function testNobodyRemovesTheirOwnAccess(): void
    {
        [$id, $token] = $this->person(self::everything());
        $this->person(self::everything());
        $own = $this->rolesOf($id)[0];

        $role = $this->api($token, 'GET', "/roles/$own")['data'];
        foreach ([['active' => false, 'access' => []], ['active' => true, 'access' => ['team' => 'none']], ['active' => true, 'access' => ['team' => 'view']]] as $change) {
            $this->api($token, 'PUT', "/roles/$own", ['name' => 'Me', 'version' => $role['version']] + $change);
            $this->assertRefused(409, 'own_access');
        }
        $this->api($token, 'DELETE', "/roles/$own/members/$id");
        $this->assertRefused(409, 'own_access');
        $this->api($token, 'PUT', "/users/$id/roles", ['roleIds' => [], 'version' => $this->api($token, 'GET', "/users/$id")['data']['version']]);
        $this->assertRefused(409, 'own_access');
        $this->api($token, 'PUT', "/customers/$id", ['active' => false]);
        $this->assertRefused(409, 'own_account');

        $spare = $this->role(self::everything());
        $email = $this->em()->find(User::class, $id)->getEmail();
        $this->api($token, 'POST', "/roles/$spare/members", ['email' => $email]);
        $this->api($token, 'DELETE', "/roles/$own/members/$id");
        self::assertResponseIsSuccessful();
        self::assertSame([$spare], $this->rolesOf($id), 'A second role giving the same access makes the change possible.');
    }

    public function testACustomerManagerCannotLockAnAdministratorOut(): void
    {
        [$adminId, $admin] = $this->person(self::everything());
        [$managerId, $token] = $this->person(['customers' => 'manage']);
        $this->api($token, 'PUT', "/customers/$adminId", ['active' => false]);
        $this->assertRefused(403, 'account_stronger');

        [$customerId] = $this->person([], null);
        foreach ([false, true] as $active) {
            self::assertSame($active, $this->api($token, 'PUT', "/customers/$customerId", ['active' => $active])['data']['active']);
        }
        self::assertFalse($this->api($admin, 'PUT', "/customers/$managerId", ['active' => false])['data']['active']);
        $this->api($token, 'GET', '/customers');
        self::assertContains($this->httpStatus(), [401, 403], 'A deactivated account loses its access at once.');
    }

    public function testTheLastAdministratorCannotBeRemoved(): void
    {
        [$adminId] = $this->person(['team' => 'manage']);
        // Can assign roles, but cannot manage them: not an administrator of the team.
        $helperRole = $this->role(['team' => 'view'], ['users.assign_roles', 'roles.manage']);
        $this->em()->getConnection()->executeStatement('DELETE a FROM role_permission_assignment a INNER JOIN permission p ON p.id = a.permission_id WHERE a.role_id = ? AND p.module = ? AND p.action = ?', [$helperRole, 'roles', 'read']);
        [, $token] = $this->person([], $helperRole);
        $adminRole = $this->role(['team' => 'none'], ['users.assign_roles', 'roles.manage']);
        $viewRole = $this->role(['team' => 'view']);
        $em = $this->em();
        $admin = $em->find(User::class, $adminId);
        $admin->replaceRoles([$em->find(Role::class, $adminRole), $em->find(Role::class, $viewRole)]);
        $em->flush();

        $this->api($token, 'DELETE', "/roles/$adminRole/members/$adminId");
        $this->assertRefused(409, 'last_administrator');
        self::assertContains($adminRole, $this->rolesOf($adminId));
    }

    public function testChangesWaitForEachOther(): void
    {
        [, $token] = $this->person(self::everything());
        $connection = $this->em()->getConnection();
        $other = DriverManager::getConnection($connection->getParams());
        $other->beginTransaction();
        $other->fetchFirstColumn('SELECT id FROM user_role ORDER BY id FOR UPDATE');
        $connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');

        $this->api($token, 'POST', '/roles', ['name' => 'During another change', 'access' => []]);
        self::assertSame(500, $this->httpStatus(), 'Nothing is written while another change is running.');
        $other->rollBack();
        $this->api($token, 'POST', '/roles', ['name' => 'Afterwards', 'access' => []]);
        self::assertResponseStatusCodeSame(201);
    }

    public function testPermissionsCanNoLongerBeCreatedByHand(): void
    {
        [, $token] = $this->person(self::everything());
        $this->api($token, 'POST', '/permissions', ['module' => 'x', 'action' => 'y', 'label' => 'z']);
        self::assertResponseStatusCodeSame(405);
    }

    /** @return array<string, string> */
    private static function everything(): array
    {
        return array_map(array_key_last(...), AccessAreas::AREAS);
    }

    /** @param array<string, string> $access @param list<string> $extra */
    private function role(array $access, array $extra = []): string
    {
        $em = $this->em();
        $role = new Role('test_'.bin2hex(random_bytes(4)), 'Test');
        $codes = $extra;
        foreach ($access as $area => $level) {
            $codes = [...$codes, ...AccessAreas::codes($area, $level)];
        }
        foreach (array_unique($codes) as $code) {
            [$module, $action] = explode('.', $code);
            $permission = $em->getRepository(Permission::class)->findOneBy(['module' => $module, 'action' => $action]) ?? new Permission($module, $action, $code);
            $em->persist($permission->setActive(true));
            $role->addPermission($permission);
        }
        $em->persist($role);
        $em->flush();

        return $role->getId();
    }

    /** @param array<string, string> $access @return array{string, string} account ID and token */
    private function person(array $access, ?string $roleId = null, ?string $email = null): array
    {
        $roleId ??= $access === [] ? null : $this->role($access);
        $em = $this->em();
        $email ??= bin2hex(random_bytes(6)).'@example.test';
        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]) ?? new User($email);
        $user->setPassword('unused')->setActive(true)->replaceRoles($roleId === null ? [] : [$em->find(Role::class, $roleId)]);
        $user->setEmailVerifiedAt(new \DateTimeImmutable());
        $em->persist($user);
        $em->flush();

        return [$user->getId(), static::getContainer()->get('lexik_jwt_authentication.jwt_manager')->create($user)];
    }

    /** @return list<string> */
    private function rolesOf(string $userId): array
    {
        return array_values(array_map(static fn (Role $role): string => $role->getId(), $this->em()->find(User::class, $userId)->getAssignedRoles()->toArray()));
    }

    /** @return list<string> */
    private function codes(string $roleId): array
    {
        return array_values(array_map(static fn (Permission $permission): string => $permission->getCode(), $this->em()->find(Role::class, $roleId)->getPermissions()->toArray()));
    }

    private ?array $last = null;

    private function api(string $token, string $method, string $path, array $body = []): ?array
    {
        $this->em();
        $this->client->jsonRequest($method, '/api/v1/admin'.$path, $body, ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        return $this->last = json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    private function assertRefused(int $status, string $code): void
    {
        self::assertSame([$status, $code], [$this->httpStatus(), $this->last['errors'][0]['code'] ?? null]);
    }
}
