<?php

namespace App\Services;

use RuntimeException;

/** Message volontairement non envoyé (canal désactivé, pas d'opt-in, modèle non approuvé). */
class SkippedMessage extends RuntimeException {}
