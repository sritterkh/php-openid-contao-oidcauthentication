<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Tests\Unit;

use Contao\DataContainer;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sritterkh\ContaoOidcAuthentication\EventListener\IdentityListener;
use Symfony\Component\Translation\IdentityTranslator;

#[CoversClass(IdentityListener::class)]
final class IdentityListenerTest extends TestCase
{
    private Connection $db;
    private IdentityListener $listener;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'sqlite3', 'memory' => true]);
        $this->db->executeStatement("CREATE TABLE tl_member (id INTEGER PRIMARY KEY, username TEXT DEFAULT '', firstname TEXT DEFAULT '', lastname TEXT DEFAULT '')");
        $this->db->executeStatement("CREATE TABLE tl_user (id INTEGER PRIMARY KEY, username TEXT DEFAULT '', name TEXT DEFAULT '')");
        $this->db->executeStatement('CREATE TABLE tl_oidcauthentication_identity (id INTEGER PRIMARY KEY AUTOINCREMENT, context TEXT, subject TEXT, user_id INTEGER)');
        $this->db->insert('tl_member', ['id' => 1, 'username' => 'member1', 'firstname' => 'Ada', 'lastname' => 'Example']);
        $this->db->insert('tl_user', ['id' => 1, 'username' => 'editor1', 'name' => '']);
        foreach ([['frontend', 1], ['backend', 1], ['frontend', 2]] as [$context, $userId]) {
            $this->db->insert('tl_oidcauthentication_identity', ['context' => $context, 'subject' => 's' . $userId, 'user_id' => $userId]);
        }
        $this->listener = new IdentityListener($this->db, new IdentityTranslator());
    }

    #[Test]
    public function theListShowsTheLinkedAccount(): void
    {
        $columns = ['1', 'frontend', 'keycloak', 's1', '2026-12-29'];

        self::assertSame('Ada Example (member1)', $this->listener->label(['context' => 'frontend', 'user_id' => 1], '', $this->dataContainer(null), $columns)[0]);
        self::assertSame('editor1', $this->listener->label(['context' => 'backend', 'user_id' => 1], '', $this->dataContainer(null), $columns)[0]);
        self::assertSame('tl_oidcauthentication_identity.deleted', $this->listener->label(['context' => 'frontend', 'user_id' => 2], '', $this->dataContainer(null), $columns)[0]);
        self::assertSame($columns, $this->listener->label(['context' => 'unknown', 'user_id' => 1], '', $this->dataContainer(null), $columns));
    }

    #[Test]
    public function linksAreRemovedWithTheirAccount(): void
    {
        $this->listener->memberDeleted($this->dataContainer(1));

        self::assertSame([['backend', 1], ['frontend', 2]], \array_map(
            static fn(array $row): array => [$row['context'], (int) (is_numeric($row['user_id']) ? $row['user_id'] : 0)],
            $this->db->fetchAllAssociative('SELECT context, user_id FROM tl_oidcauthentication_identity ORDER BY context, user_id'),
        ));

        $this->listener->userDeleted($this->dataContainer(1));
        self::assertEquals(1, $this->db->fetchOne('SELECT COUNT(*) FROM tl_oidcauthentication_identity'));
    }

    private function dataContainer(?int $id): DataContainer
    {
        $dc = self::createStub(DataContainer::class);
        $dc->method('__get')->willReturnCallback(static fn(string $key): ?int => $key === 'id' ? $id : null);

        return $dc;
    }
}
