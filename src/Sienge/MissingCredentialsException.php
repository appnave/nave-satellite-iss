<?php

namespace Nave\IssSatellite\Sienge;

use RuntimeException;

class MissingCredentialsException extends RuntimeException
{
    /**
     * @param  array<int, string>  $missing  Chaves obrigatórias que não foram informadas.
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct(sprintf('Credenciais do Sienge não informadas: %s.', implode(', ', $missing)));
    }
}
