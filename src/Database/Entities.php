<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Database;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use EugeneErg\Assert\Lookup\Rows;
use LogicException;
use Override;

/**
 * The entities of the application, for #[Exists] and #[Unique]. The filters of Doctrine apply, as to any query of it.
 *
 * @internal
 */
final class Entities implements Rows
{
    /** @var null|Closure(): ?ManagerRegistry an attribute has no container: the bundle tells where the managers are */
    private static ?Closure $managers = null;

    /**
     * @param class-string $class of the entity
     */
    public function __construct(private readonly string $class) {}

    /**
     * @param null|Closure(): ?ManagerRegistry $managers
     */
    public static function from(?Closure $managers): void
    {
        self::$managers = $managers;
    }

    #[Override]
    public function among(array $values, bool $keys): iterable
    {
        $manager = $this->manager();
        $entity = $manager->getClassMetadata($this->class);
        $query = $manager->createQueryBuilder()->from($this->class, 'e')->distinct();

        foreach (array_keys($values) as $index => $field) {
            $path = self::path($entity, $field);
            $in = "{$path} IN (:value{$index})";
            $query->addSelect("{$path} AS field{$index}")
                ->andWhere(\in_array(null, $values[$field], true) ? "{$in} OR {$path} IS NULL" : $in)
                ->setParameter("value{$index}", self::stored($manager, $entity, $field, $values[$field]), ArrayParameterType::STRING)
            ;
        }

        if ($keys) {
            $query->addSelect("e.{$entity->getSingleIdentifierFieldName()} AS identifier");
        }

        foreach ($query->getQuery()->getScalarResult() as $row) {
            yield array_values((array) $row);
        }
    }

    #[Override]
    public function has(array $row, ?string $except): bool
    {
        $manager = $this->manager();
        $entity = $manager->getClassMetadata($this->class);
        $identifier = $entity->getSingleIdentifierFieldName();
        $query = $manager->createQueryBuilder()->select("COUNT(e.{$identifier})")->from($this->class, 'e');

        foreach (array_keys($row) as $index => $field) {
            $path = self::path($entity, $field);
            $value = $row[$field] ?? null;

            if ($value === null) {
                $query->andWhere("{$path} IS NULL");
            } else {
                $query->andWhere("{$path} IN (:value{$index})")
                    ->setParameter("value{$index}", self::stored($manager, $entity, $field, [$value]), ArrayParameterType::STRING)
                ;
            }
        }

        $excepted = $except === null ? [] : self::stored($manager, $entity, $identifier, [$except]);

        // of no identifier at all SQL would tell nothing
        if ($excepted !== []) {
            $query->andWhere("e.{$identifier} NOT IN (:except)")->setParameter('except', $excepted, ArrayParameterType::STRING);
        }

        return $query->getQuery()->getSingleScalarResult() !== 0;
    }

    /**
     * The values as the database keeps them, by the type of the field: a UUID may be bytes there. A value the type
     * cannot take is that of no entity.
     *
     * @param ClassMetadata<object> $entity
     * @param list<null|string>     $values
     *
     * @return list<mixed>
     */
    private static function stored(EntityManagerInterface $manager, ClassMetadata $entity, string $field, array $values): array
    {
        while ($entity->hasAssociation($field)) {
            $entity = $manager->getClassMetadata($entity->getAssociationTargetClass($field));
            $field = $entity->getSingleIdentifierFieldName();
        }

        $type = $entity->getTypeOfField($field) ?? throw new LogicException(\sprintf('%s has no field "%s".', $entity->getName(), $field));
        $stored = [];

        foreach ($values as $value) {
            try {
                $stored[] = $manager->getConnection()->convertToDatabaseValue($value, $type);
            } catch (ConversionException) {
                continue;
            }
        }

        return $stored;
    }

    /**
     * @param ClassMetadata<object> $entity
     */
    private static function path(ClassMetadata $entity, string $field): string
    {
        return $entity->hasAssociation($field) ? "IDENTITY(e.{$field})" : "e.{$field}";
    }

    private function manager(): EntityManagerInterface
    {
        $managers = self::$managers === null ? null : (self::$managers)();
        $manager = $managers?->getManagerForClass($this->class);

        return $manager instanceof EntityManagerInterface
            ? $manager
            : throw new LogicException(\sprintf('#[Exists] and #[Unique] ask Doctrine about entities: %s is none, or AssertBundle is not on.', $this->class));
    }
}
