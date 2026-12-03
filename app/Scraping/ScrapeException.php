<?php

namespace App\Scraping;

class ScrapeException extends \RuntimeException
{
    public function isNotFound(): bool
    {
        return in_array($this->getCode(), [404, 410], true);
    }
}
