<?php

namespace App\Enums;

enum Role: int
{
    case Host = 1;
    case Admin = 2;
    case Leader = 3;
    case Examiner = 4;

    public function label(): string
    {
        return $this->name;
    }
}
