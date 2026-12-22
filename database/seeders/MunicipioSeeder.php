<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class MunicipioSeeder extends Seeder
{
    /** Fontes: localidades do IBGE e coordenadas de github.com/kelvins/municipios-brasileiros. */
    public function run(): void
    {
        LazyCollection::make(function () {
            $csv = fopen(database_path('data/municipios.csv'), 'r');
            $colunas = fgetcsv($csv, escape: '');
            while ($linha = fgetcsv($csv, escape: '')) {
                yield array_map(fn ($v) => $v === '' ? null : $v, array_combine($colunas, $linha));
            }
        })->chunk(1000)->each(fn ($lote) => DB::table('municipios')->upsert($lote->values()->all(), 'codigo_ibge'));
    }
}
