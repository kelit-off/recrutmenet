<?php

namespace App\Exceptions;

use DomainException;

/**
 * Transition de candidature impossible (mauvais statut, règle métier non respectée).
 * Le message est destiné à l'utilisateur, en français.
 */
class WorkflowException extends DomainException {}
