<?php

namespace App\Support;

use RuntimeException;

// FPM Connect refused to give this member a pass (no account, disabled, shared member id, admin, no permission).
class ConnectNoAccess extends RuntimeException
{
}
