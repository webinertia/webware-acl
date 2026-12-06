<?php

declare(strict_types=1);

namespace WebwareTest\Acl\Repository;

use PhpDb\Sql\Delete;
use PhpDb\Sql\Insert;
use PhpDb\Sql\Select;
use PhpDb\Sql\Update;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webware\Acl\Entity\Role;
use Webware\Acl\Repository\RoleRepository;
use WebwareTest\Acl\Support\PhpDbAdapterMockTrait;

#[CoversClass(RoleRepository::class)]
final class RoleRepositoryTest extends TestCase
{
    use PhpDbAdapterMockTrait;

    #[Test]
    public function deleteExecutesDeleteStatement(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [],
        ]));

        $repo->delete('Admin');

        self::assertInstanceOf(Delete::class, $this->preparedSqlObjects[0]);
    }

    #[Test]
    public function fetchAclRoleRegistryBuildsParentHierarchy(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['id' => 1, 'roleId' => 'Admin', 'parentId' => null],
                ['id' => 2, 'roleId' => 'Manager', 'parentId' => '["Admin"]'],
            ],
        ]));

        $registry = $repo->fetchAclRoleRegistry();

        self::assertArrayHasKey('Admin', $registry->getRoles());
        self::assertArrayHasKey('Manager', $registry->getRoles());
        self::assertArrayHasKey('Admin', $registry->getParents('Manager'));
    }

    #[Test]
    public function fetchAclRoleRegistryHandlesMultipleParents(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['id' => 1, 'roleId' => 'Admin', 'parentId' => null],
                ['id' => 2, 'roleId' => 'Editor', 'parentId' => null],
                ['id' => 3, 'roleId' => 'Manager', 'parentId' => '["Admin","Editor"]'],
            ],
        ]));

        $registry = $repo->fetchAclRoleRegistry();

        self::assertArrayHasKey('Admin', $registry->getRoles());
        self::assertArrayHasKey('Editor', $registry->getRoles());
        self::assertArrayHasKey('Manager', $registry->getRoles());
        self::assertArrayHasKey('Admin', $registry->getParents('Manager'));
        self::assertArrayHasKey('Editor', $registry->getParents('Manager'));
    }

    #[Test]
    public function fetchAclRoleRegistryQueuesEveryChildOfAProcessedRole(): void
    {
        // Admin's children are visited in order, and the first one keeps an in-degree
        // because it also has a second parent, so the scan must carry on to the next.
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['id' => 1, 'roleId' => 'Admin', 'parentId' => null],
                ['id' => 2, 'roleId' => 'Editor', 'parentId' => '["Admin","Other"]'],
                ['id' => 3, 'roleId' => 'Manager', 'parentId' => '["Admin"]'],
                ['id' => 4, 'roleId' => 'Other', 'parentId' => null],
            ],
        ]));

        $roles = $repo->fetchAclRoleRegistry()->getRoles();

        self::assertArrayHasKey('Admin', $roles);
        self::assertArrayHasKey('Editor', $roles);
        self::assertArrayHasKey('Manager', $roles);
        self::assertArrayHasKey('Other', $roles);
    }

    #[Test]
    public function fetchAclRoleRegistrySeedsEveryRootRole(): void
    {
        // The child is listed first, so the parent carries an in-degree when the queue is
        // seeded: the seeding loop must skip it and keep looking for roots.
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['id' => 1, 'roleId' => 'Manager', 'parentId' => '["Admin"]'],
                ['id' => 2, 'roleId' => 'Admin', 'parentId' => null],
            ],
        ]));

        $roles = $repo->fetchAclRoleRegistry()->getRoles();

        self::assertArrayHasKey('Admin', $roles);
        self::assertArrayHasKey('Manager', $roles);
    }

    #[Test]
    public function fetchAllHydratesRoleEntities(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['id' => 1, 'roleId' => 'Admin', 'parentId' => null],
                ['id' => 2, 'roleId' => 'Manager', 'parentId' => '["Admin"]'],
            ],
        ]));

        $roles = $repo->fetchAll();

        self::assertCount(2, $roles);
        self::assertInstanceOf(Role::class, $roles[0]);
        self::assertSame('Admin', $roles[0]->getRoleId());
        self::assertSame('Manager', $roles[1]->getRoleId());

        $parents = $roles[1]->getParentId();
        self::assertIsArray($parents);
        self::assertSame('Admin', $parents[0]->getRoleId());
    }

    #[Test]
    public function fetchDirectChildrenReturnsRoleIds(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['roleId' => 'Editor'],
                ['roleId' => 'Manager'],
            ],
        ]));

        self::assertSame(['Editor', 'Manager'], $repo->fetchDirectChildren('Admin'));

        $select = $this->preparedSqlObjects[0];
        self::assertInstanceOf(Select::class, $select);
        self::assertSame(['roleId'], $select->getRawState('columns'));
        self::assertSame(['Admin'], $this->whereValues(0));
    }

    #[Test]
    public function removeFromParentsUpdatesEveryChild(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [
                ['id' => 1, 'parentId' => '["Admin","Editor"]'],
                ['id' => 2, 'parentId' => '["Editor"]'],
            ],
            [],
            [],
        ]));

        $repo->removeFromParents('Editor');

        $select = $this->preparedSqlObjects[0];
        self::assertInstanceOf(Select::class, $select);
        self::assertSame(['id', 'parentId'], $select->getRawState('columns'));
        self::assertSame(['Editor'], $this->whereValues(0));

        $first = $this->preparedSqlObjects[1];
        self::assertInstanceOf(Update::class, $first);
        // Only the removed role is dropped from the parent list.
        self::assertSame(['parentId' => '["Admin"]'], $first->getRawState('set'));
        self::assertSame(['id', 1], $this->whereValues(1));

        $second = $this->preparedSqlObjects[2];
        self::assertInstanceOf(Update::class, $second);
        self::assertSame(['parentId' => '[]'], $second->getRawState('set'));
        self::assertSame(['id', 2], $this->whereValues(2));
    }

    #[Test]
    public function saveInsertsNewRoleAndReturnsGeneratedId(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [],
            [],
        ]));

        self::assertSame(7, $repo->save('Editor', ['Admin']));

        $select = $this->preparedSqlObjects[0];
        self::assertInstanceOf(Select::class, $select);
        self::assertSame(['id'], $select->getRawState('columns'));
        self::assertSame(1, $select->getRawState('limit'));
        self::assertSame(['roleId', 'Editor'], $this->whereValues(0));

        $insert = $this->preparedSqlObjects[1];
        self::assertInstanceOf(Insert::class, $insert);
        self::assertSame(['roleId', 'parentId'], $insert->getRawState('columns'));
    }

    #[Test]
    public function saveReportsFailureWhenTheUpdateChangesNothing(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [['id' => 42]],
            [],
        ], affectedRows: [0, 0]));

        self::assertFalse($repo->save('Admin', ['Editor']));
    }

    #[Test]
    public function saveUpdatesExistingRoleAndReturnsRowId(): void
    {
        $repo = $this->createRoleRepository($this->createAdapter([
            [['id' => 42]],
            [],
        ]));

        self::assertSame(42, $repo->save('Admin', ['Editor']));

        $select = $this->preparedSqlObjects[0];
        self::assertInstanceOf(Select::class, $select);
        self::assertSame(['id'], $select->getRawState('columns'));
        self::assertSame(1, $select->getRawState('limit'));
        self::assertSame(['roleId', 'Admin'], $this->whereValues(0));

        $update = $this->preparedSqlObjects[1];
        self::assertInstanceOf(Update::class, $update);
        self::assertSame(['parentId' => '["Editor"]'], $update->getRawState('set'));
        self::assertSame(['roleId', 'Admin'], $this->whereValues(1));
    }

    private function whereValues(int $index): array
    {
        $values = [];
        $data   = $this->preparedSqlObjects[$index]->getRawState('where')->getExpressionData();

        foreach ($data['values'] ?? [] as $argument) {
            $values[] = $argument->getValue();
        }

        foreach ($data['predicates'] ?? [] as $predicate) {
            $values[] = $predicate['left']['identifier'] ?? null;
            $values[] = $predicate['right']['value'] ?? null;
        }

        return $values;
    }
}
