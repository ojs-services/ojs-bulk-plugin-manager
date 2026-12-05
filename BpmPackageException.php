<?php

/**
 * @file plugins/generic/bulkPluginManager/BpmPackageException.php
 *
 * @class BpmPackageException
 * @brief A package was refused before anything changed; carries a short code
 * the page uses to show the message in the selected language.
 */

namespace APP\plugins\generic\bulkPluginManager;

use Exception;

class BpmPackageException extends Exception
{
    public function __construct(private string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** noChecksum, checksumMismatch, untrustedRedirect or badUrl */
    public function getReason(): string
    {
        return $this->reason;
    }
}
