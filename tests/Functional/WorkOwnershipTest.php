<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Work;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A user must never edit or delete another user's work entries (IDOR).
 */
final class WorkOwnershipTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private User $owner;
    private User $other;
    private Work $work;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $this->owner = $this->fill(new User(), ['email' => 'owner@test.local', 'roles' => ['ROLE_USER']]);
        $this->other = $this->fill(new User(), ['email' => 'other@test.local', 'roles' => ['ROLE_USER']]);
        $this->work = $this->fill(new Work(), ['user' => $this->owner]);
        $this->entityManager->flush();
    }

    public function testOtherUserCannotEditTheEntry(): void
    {
        $this->client->loginUser($this->other);
        $this->client->request('GET', $this->url('edit'));

        self::assertResponseStatusCodeSame(404);
    }

    public function testOtherUserCannotDeleteTheEntry(): void
    {
        $this->client->loginUser($this->other);
        $this->client->request('POST', $this->url('delete'));

        self::assertResponseStatusCodeSame(404);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Work::class, $this->work->getId()));
    }

    public function testOwnerCanOpenTheEditForm(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', $this->url('edit'));

        self::assertResponseIsSuccessful();
    }

    public function testDeleteRequiresPost(): void
    {
        $this->client->loginUser($this->owner);
        $this->client->request('GET', $this->url('delete'));

        self::assertResponseStatusCodeSame(405);
    }

    private function url(string $action): string
    {
        return sprintf('/%d/%s/%d', $this->owner->getId(), $action, $this->work->getId());
    }

    /**
     * Sets the given values, fills every other non-nullable column with a dummy value, persists.
     *
     * @template T of object
     * @param T $entity
     * @param array<string, mixed> $values
     * @return T
     */
    private function fill(object $entity, array $values): object
    {
        $metadata = $this->entityManager->getClassMetadata($entity::class);

        foreach ($metadata->getFieldNames() as $field) {
            if ($metadata->isIdentifier($field) || array_key_exists($field, $values) || $metadata->isNullable($field)) {
                continue;
            }
            $values[$field] = match ($metadata->getTypeOfField($field)) {
                'integer', 'smallint', 'bigint' => 1,
                'boolean' => false,
                'float', 'decimal' => 1.0,
                'json', 'array', 'simple_array' => [],
                'date', 'datetime', 'datetimetz', 'time' => new DateTime('2026-01-05 09:00'),
                'date_immutable', 'datetime_immutable' => new DateTimeImmutable('2026-01-05 09:00'),
                default => substr('t' . $field, 0, (int) ($metadata->getFieldMapping($field)->length ?? 255)),
            };
        }

        foreach ($values as $property => $value) {
            (new ReflectionProperty($entity, $property))->setValue($entity, $value);
        }

        $this->entityManager->persist($entity);

        return $entity;
    }
}
