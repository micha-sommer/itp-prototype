<?php

namespace App\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class SeasonResetService
{
    private const array DEPENDENT_TABLES = ['invoice_position', 'invoice', 'official', 'contestant'];
    private const string REGISTRATION_TABLE = 'registration';
    private const string MESSENGER_TABLE = 'messenger_messages';

    /**
     * @param list<string> $keepEmails
     */
    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%app.season_reset.keep_emails%')]
        private readonly array $keepEmails,
    ) {
    }

    /**
     * @return list<string>
     */
    public function getKeepEmails(): array
    {
        return $this->keepEmails;
    }

    /**
     * @return list<string>
     */
    public function getMissingKeepEmails(): array
    {
        $found = $this->connection->fetchFirstColumn(
            'SELECT email FROM ' . self::REGISTRATION_TABLE . ' WHERE email IN (?)',
            [$this->keepEmails],
            [ArrayParameterType::STRING],
        );

        return array_values(array_diff($this->keepEmails, $found));
    }

    /**
     * @return array<string, int> rows that would be deleted, per table
     */
    public function preview(): array
    {
        $counts = [];
        foreach (self::DEPENDENT_TABLES as $table) {
            $counts[$table] = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table);
        }
        $counts[self::REGISTRATION_TABLE] = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::REGISTRATION_TABLE . ' WHERE email NOT IN (?)',
            [$this->keepEmails],
            [ArrayParameterType::STRING],
        );
        $counts[self::MESSENGER_TABLE] = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::MESSENGER_TABLE);

        return $counts;
    }

    /**
     * @return array<string, int> next auto-increment value, per table
     */
    public function reset(): array
    {
        if ($this->keepEmails === []) {
            throw new RuntimeException('No registrations to keep are configured (app.season_reset.keep_emails).');
        }
        $missing = $this->getMissingKeepEmails();
        if ($missing !== []) {
            throw new RuntimeException('Registrations to keep not found: ' . implode(', ', $missing));
        }

        $this->connection->transactional(function (Connection $connection): void {
            foreach (self::DEPENDENT_TABLES as $table) {
                $connection->executeStatement('DELETE FROM ' . $table);
            }
            $connection->executeStatement(
                'DELETE FROM ' . self::REGISTRATION_TABLE . ' WHERE email NOT IN (?)',
                [$this->keepEmails],
                [ArrayParameterType::STRING],
            );
            $connection->executeStatement('DELETE FROM ' . self::MESSENGER_TABLE);
        });

        // ALTER TABLE implicitly commits in MySQL, so it cannot be part of the transaction above.
        $nextIds = [];
        foreach ([...self::DEPENDENT_TABLES, self::REGISTRATION_TABLE] as $table) {
            $nextId = (int) $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) + 1 FROM ' . $table);
            $this->connection->executeStatement('ALTER TABLE ' . $table . ' AUTO_INCREMENT = ' . $nextId);
            $nextIds[$table] = $nextId;
        }

        return $nextIds;
    }
}
