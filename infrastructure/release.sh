#!/bin/sh
# Publica uma versão no servidor, com backup antes e volta automática se a saúde falhar.
#   release.sh api <tag> | release.sh frontend <tag> | release.sh rollback | release.sh backup
set -eu
cd "$(dirname "$0")"
touch .versoes
dc() { docker compose --env-file .env --env-file .versoes -f docker-compose.prod.yml "$@"; }

backup() {
  mkdir -p backups && chmod 700 backups
  arquivo="backups/radar-$(date +%Y%m%d-%H%M%S).dump"
  dc exec -T postgres sh -c 'pg_dump -Fc -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$arquivo.parcial"
  # Confere que o arquivo é legível antes de aceitar.
  dc exec -T postgres pg_restore -l < "$arquivo.parcial" > /dev/null
  mv "$arquivo.parcial" "$arquivo"
  # Documentos enviados pelas empresas: ao contrário dos editais, não há de onde baixar de novo.
  empresas="${arquivo%.dump}-empresas.tar.gz"
  dc run --rm -T --no-deps api sh -c 'mkdir -p storage/app/private/empresas && tar -C storage/app/private -czf - empresas' > "$empresas.parcial"
  tar -tzf "$empresas.parcial" > /dev/null
  mv "$empresas.parcial" "$empresas"
  find backups -name 'radar-*' -mtime +14 -delete
  echo "Backup: $arquivo e $empresas"
}

# Encadeado com && porque "set -e" não vale dentro de uma função chamada em "if".
subir() {
  dc pull --quiet --ignore-pull-failures || true
  dc up -d --wait --wait-timeout 60 postgres redis &&
    dc run --rm -T api php artisan migrate --force --seed &&
    # O nginx só fica saudável se API, banco e Redis responderem.
    dc up -d --wait --wait-timeout 180 --remove-orphans
}

voltar() {
  [ -s .versoes.anterior ] || { echo "Não há versão anterior registrada." >&2; exit 1; }
  cp .versoes .versoes.falha
  cp .versoes.anterior .versoes
  subir
  echo "Voltou para:"; cat .versoes
}

case "${1:-}" in
  api) chave=API_TAG ;;
  frontend) chave=FRONTEND_TAG ;;
  rollback) voltar; exit ;;
  backup) backup; exit ;;
  *) echo "uso: release.sh api|frontend <tag> | rollback | backup" >&2; exit 2 ;;
esac
echo "${2:?informe a tag}" | grep -qE '^[A-Za-z0-9._-]+$' || { echo "Tag inválida." >&2; exit 2; }

if [ -n "$(dc ps -q postgres 2>/dev/null || true)" ]; then backup; fi
cp .versoes .versoes.anterior
{ grep -v "^$chave=" .versoes.anterior || true; echo "$chave=$2"; } > .versoes
grep -q '^API_TAG=' .versoes && grep -q '^FRONTEND_TAG=' .versoes || { echo "$chave registrada. Falta publicar a outra parte para subir."; exit; }

if ! subir; then
  echo "A versão nova não ficou saudável." >&2
  dc logs --tail 40 api nginx frontend >&2 || true
  voltar
  exit 1
fi
echo "No ar:"; cat .versoes
