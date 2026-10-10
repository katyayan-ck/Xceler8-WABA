<?php

namespace App\Jobs\Platform;

/**
 * @deprecated DEC-113 (to-do 1.10): renamed to FlagMissingCallRecordingsJob. This empty alias stays for one release, so a job queued
 *             under the old class name before the deploy still unserialises and runs; delete it with to-do 1.15.
 *             Never dispatch it.
 */
class FlagMissingCallRecordings extends FlagMissingCallRecordingsJob {}
