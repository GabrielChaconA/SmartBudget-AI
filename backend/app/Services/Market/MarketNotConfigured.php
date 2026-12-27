<?php

namespace App\Services\Market;

/** Falta la llave del proveedor en backend/.env: es un problema de configuración, no del proveedor. */
class MarketNotConfigured extends MarketUnavailable {}
