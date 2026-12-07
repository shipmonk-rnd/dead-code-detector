<?php declare(strict_types = 1);

namespace DeadClassDoctrine;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\Mapping as ORM;

final class Version20240101000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
    }
}

abstract class NeverExtendedMigration extends AbstractMigration // error: Unused class DeadClassDoctrine\NeverExtendedMigration
{
}

#[ORM\Entity]
class MappedEntity
{
}

#[ORM\Embeddable]
class MappedEmbeddable
{
}

#[ORM\MappedSuperclass]
abstract class MappedSuperclass
{
}

class NotMapped // error: Unused class DeadClassDoctrine\NotMapped
{
}
