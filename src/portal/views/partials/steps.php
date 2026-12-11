<?php /** @var int $step current step (1 to 4) @var ?string $lastLabel label for step 4 @var ?bool $stepDone true once the current step is finished (a confirmed booking) */
$names = [1 => 'Choose', 2 => 'Your details', 3 => 'Pay', 4 => $lastLabel ?? 'Confirmed']; ?>
<nav aria-label="Booking steps" class="no-print mb-8">
  <ol class="steps flex-wrap">
    <?php foreach ($names as $n => $label) { $isDone = $n < $step || ($n === $step && !empty($stepDone)); ?>
      <li class="<?= $isDone ? 'done' : '' ?>"<?= $n === $step ? ' aria-current="step"' : '' ?>>
        <span class="step-dot" aria-hidden="true"><?= $isDone ? icon('check', 'size-3.5') : $n ?></span>
        <span class="<?= $n === $step ? '' : 'sr-only sm:not-sr-only' ?>"><?= e($label) ?><?= $isDone ? '<span class="sr-only"> (done)</span>' : '' ?></span>
      </li>
    <?php } ?>
  </ol>
</nav>
