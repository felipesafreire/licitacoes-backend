<?php

namespace App\Modules\Editais\Domain;

use RuntimeException;

/** O arquivo existe, mas não há como tirar texto dele. Repetir não resolve. */
final class ArquivoIlegivel extends RuntimeException {}
