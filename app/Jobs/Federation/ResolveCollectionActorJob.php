<?php

namespace App\Jobs\Federation;

/** Keeps actor jobs from older deployments readable by the queue. */
final class ResolveCollectionActorJob extends ResolveCollectionItemJob {}
