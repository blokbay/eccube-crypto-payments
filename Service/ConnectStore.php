<?php

/*
 * Blokbay crypto payments for EC-CUBE 4.2 / 4.3
 * (c) Blokbay, MIT License. https://blokbay.com/docs/api
 */

namespace Plugin\BlokbayPayment\Service;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Data of the one-click connection (connected account, date of the last signed event, coins, cached server switch) in its own small table,
 * created the first time it is needed: no change to the settings table (the keys stay where they were) and nothing to migrate when the
 * plugin is updated. No secret is kept here.
 */
class ConnectStore
{
    const TABLE = 'plg_blokbay_payment_connect';

    /** @var \Doctrine\DBAL\Connection */
    private $conn;

    public function __construct(EntityManagerInterface $em)
    {
        $this->conn = $em->getConnection();
    }

    /** @return array */
    public function get()
    {
        try {
            $row = $this->conn->executeQuery('SELECT data FROM ' . self::TABLE . ' WHERE id = 1')->fetchAssociative();
        } catch (\Throwable $e) {
            return []; // table not created yet
        }
        $data = is_array($row) && isset($row['data']) ? json_decode((string) $row['data'], true) : null;

        return is_array($data) ? $data : [];
    }

    public function set(array $data)
    {
        $this->conn->executeStatement('CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (id INT NOT NULL, data TEXT, PRIMARY KEY (id))');
        $json = json_encode($data);
        if ($this->conn->executeStatement('UPDATE ' . self::TABLE . ' SET data = ? WHERE id = 1', [$json]) < 1) {
            try {
                $this->conn->executeStatement('INSERT INTO ' . self::TABLE . ' (id, data) VALUES (1, ?)', [$json]);
            } catch (\Throwable $e) {
                // a parallel request inserted the row first (or the value did not change): nothing else to do
            }
        }
    }

    public function merge(array $patch)
    {
        $this->set($patch + $this->get());
    }

    /** Remembers the time of the last signed event (shown by the status panel of the settings page). */
    public function webhookSeen()
    {
        try {
            $this->merge(['seen' => time()]);
        } catch (\Throwable $e) {
            // never make the webhook fail because of the status panel
        }
    }
}
