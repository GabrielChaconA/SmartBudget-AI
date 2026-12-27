<?php

namespace App\Services\Market;

use RuntimeException;

/**
 * El proveedor no respondió, no tiene llave o devolvió algo inesperado. No guarda la
 * excepción original: su mensaje puede traer la URL con la llave.
 */
class MarketUnavailable extends RuntimeException {}
