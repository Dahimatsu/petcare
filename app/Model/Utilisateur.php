<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * ActiveRecord model for clinic users.
 *
 * @property int         $id
 * @property string      $nom
 * @property string|null $prenom
 * @property string      $email
 * @property string|null $telephone
 * @property string      $hash_password
 * @property int         $id_role
 * @property int|null    $id_fonction
 * @property int         $actif
 * @property string      $created_at
 */
class Utilisateur extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'utilisateur');
    }
}
