<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use OndeVai\Services\Coordinates;
use PDO;

/** All SQL for the users table. */
final class UserRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM users WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->fetch() ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM users WHERE email = :email');
        $statement->execute(['email' => $email]);

        return $statement->fetch() ?: null;
    }

    /** Returns the new user's id. */
    public function create(
        string $name,
        string $email,
        string $passwordHash,
        string $address,
        string $postcode,
        ?Coordinates $location,
        int $homeStoreId,
    ): int {
        $statement = $this->db->prepare(
            'INSERT INTO users (name, email, password_hash, address, postcode, latitude, longitude, home_store_id)
             VALUES (:name, :email, :password_hash, :address, :postcode, :latitude, :longitude, :home_store_id)
             RETURNING id'
        );
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'address' => $address,
            'postcode' => $postcode,
            'latitude' => $location?->latitude,
            'longitude' => $location?->longitude,
            'home_store_id' => $homeStoreId,
        ]);

        return (int) $statement->fetchColumn();
    }

    public function updateProfile(
        int $id,
        string $name,
        string $address,
        string $postcode,
        ?Coordinates $location,
        int $homeStoreId,
    ): void {
        $statement = $this->db->prepare(
            'UPDATE users
                SET name = :name, address = :address, postcode = :postcode,
                    latitude = :latitude, longitude = :longitude, home_store_id = :home_store_id
              WHERE id = :id'
        );
        $statement->execute([
            'id' => $id,
            'name' => $name,
            'address' => $address,
            'postcode' => $postcode,
            'latitude' => $location?->latitude,
            'longitude' => $location?->longitude,
            'home_store_id' => $homeStoreId,
        ]);
    }

    public function setCard(int $id, string $cardNumber, string $phone): void
    {
        $statement = $this->db->prepare('UPDATE users SET card_number = :card_number, phone = :phone WHERE id = :id');
        $statement->execute(['id' => $id, 'card_number' => $cardNumber, 'phone' => $phone]);
    }

    public function removeCard(int $id): void
    {
        $statement = $this->db->prepare('UPDATE users SET card_number = NULL, phone = NULL WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public function cardInUseByOther(string $cardNumber, int $userId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM users WHERE card_number = :card_number AND id <> :id');
        $statement->execute(['card_number' => $cardNumber, 'id' => $userId]);

        return $statement->fetchColumn() !== false;
    }
}
