<?php

namespace Andremellow\Feedback\Enums;

enum ActorType: string
{
    case Admin = 'admin';
    case Token = 'token';
    case System = 'system';
}
