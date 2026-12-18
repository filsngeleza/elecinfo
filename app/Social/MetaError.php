<?php

namespace App\Social;

use Illuminate\Http\Client\Response;

final class MetaError
{
    public static function from(Response $res): string
    {
        $msg = (string) ($res->json('error.message') ?? $res->body());
        $hint = in_array((int) $res->json('error.code'), [190, 102], true) ? ' (jeton expiré ou révoqué : à renouveler)' : '';

        return mb_substr('HTTP '.$res->status().' : '.$msg.$hint, 0, 480);
    }
}
