<?php
Html::css('/assets/vano/figure/figure.css');

$image = trim((string)($ui['image'] ?? ''));

if ($image === '') {
    throw new InvalidArgumentException(
        "UI 'figure': image wird benötigt."
    );
}

$alt = (string)($ui['alt'] ?? '');
$caption = trim((string)($ui['caption'] ?? ''));

?>

<figure class="va-figure">
    <img
        src="<?= Html::escape($image) ?>"
        alt="<?= Html::escape($alt) ?>"
    >

    <?php if ($caption !== ''): ?>
        <figcaption><?= Html::escape($caption) ?></figcaption>
    <?php endif; ?>
</figure>
