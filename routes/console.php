<?php

use Illuminate\Support\Facades\Schedule;

// Les jobs échoués (webhook Discord injoignable après 3 tentatives) sont conservés une semaine pour diagnostic.
Schedule::command('queue:prune-failed --hours=168')->daily();
