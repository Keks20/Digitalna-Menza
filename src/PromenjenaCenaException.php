<?php

/**
 * Kupovina je odbijena jer se iznos po trenutnim cenama razlikuje od iznosa koji je student video
 * (administrator je u međuvremenu promenio cene). Ništa nije naplaćeno.
 */
class PromenjenaCenaException extends RuntimeException
{
    /** @var float iznos po trenutnim cenama */
    public $noviIznos;

    public function __construct(float $noviIznos)
    {
        parent::__construct('Cena je u međuvremenu promenjena, proveri ponovo.');
        $this->noviIznos = $noviIznos;
    }
}
