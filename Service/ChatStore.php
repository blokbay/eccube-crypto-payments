<?php

/*
 * Blokbay crypto payments for EC-CUBE 4.2 / 4.3
 * (c) Blokbay, MIT License. https://blokbay.com/docs/api
 */

namespace Plugin\BlokbayPayment\Service;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Settings of the optional chat button (Blokbay Chat), off by default: second row of the small table of ConnectStore, so the settings
 * table does not change and there is nothing to migrate when the plugin is updated.
 */
class ChatStore
{
    /** @var \Doctrine\DBAL\Connection */
    private $conn;

    public function __construct(EntityManagerInterface $em)
    {
        $this->conn = $em->getConnection();
    }

    /** @return string JSON text, empty when nothing was saved */
    public function get()
    {
        try {
            return (string) $this->conn->executeQuery('SELECT data FROM ' . ConnectStore::TABLE . ' WHERE id = 2')->fetchOne();
        } catch (\Throwable $e) {
            return ''; // table not created yet
        }
    }

    public function set(array $settings)
    {
        $this->conn->executeStatement('CREATE TABLE IF NOT EXISTS ' . ConnectStore::TABLE . ' (id INT NOT NULL, data TEXT, PRIMARY KEY (id))');
        $this->conn->executeStatement('DELETE FROM ' . ConnectStore::TABLE . ' WHERE id = 2');
        $this->conn->executeStatement('INSERT INTO ' . ConnectStore::TABLE . ' (id, data) VALUES (2, ?)', [json_encode($settings)]);
    }
}
