<?php

namespace App\Support;

final class CpfCnpj
{
    public static function limpar(?string $valor): ?string
    {
        return preg_replace('/[^0-9A-Z]/', '', mb_strtoupper((string) $valor)) ?: null;
    }

    public static function cpfValido(string $cpf): bool
    {
        return preg_match('/^\d{11}$/', $cpf) && ! preg_match('/^(\d)\1+$/', $cpf)
            && self::digito(substr($cpf, 0, 9), 11) === $cpf[9] && self::digito(substr($cpf, 0, 10), 11) === $cpf[10];
    }

    /** Desde 2026 as 12 primeiras posições podem ter letras; cada uma vale seu código ASCII menos 48. */
    public static function cnpjValido(string $cnpj): bool
    {
        return preg_match('/^[0-9A-Z]{12}\d{2}$/', $cnpj) && ! preg_match('/^(.)\1+$/', $cnpj)
            && self::digito(substr($cnpj, 0, 12), 9) === $cnpj[12] && self::digito(substr($cnpj, 0, 13), 9) === $cnpj[13];
    }

    public static function formatar(string $v): string
    {
        return strlen($v) === 11
            ? (string) preg_replace('/^(.{3})(.{3})(.{3})(.{2})$/', '$1.$2.$3-$4', $v)
            : (string) preg_replace('/^(.{2})(.{3})(.{3})(.{4})(.{2})$/', '$1.$2.$3/$4-$5', $v);
    }

    /** Módulo 11, com pesos de 2 até o máximo, da direita para a esquerda. */
    private static function digito(string $base, int $pesoMaximo): string
    {
        $soma = 0;
        foreach (array_reverse(str_split($base)) as $i => $c) {
            $soma += (ord($c) - 48) * ($i % ($pesoMaximo - 1) + 2);
        }

        return (string) ($soma % 11 < 2 ? 0 : 11 - $soma % 11);
    }
}
