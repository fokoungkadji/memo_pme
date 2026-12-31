<?php

namespace App\Enums;

/** Rôle d'un compte (`users.role`), jamais modifiable par un formulaire. */
enum UserRole: string
{
    case User = 'user';
    case Admin = 'admin';
}
