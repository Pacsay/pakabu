<?php

$content = View::get('markupContent');

if (!is_string($content)) {
    throw new RuntimeException(
        'Markup-View: Kein gerenderter Seiteninhalt vorhanden.'
    );
}

?>
<article class="uk-article">
    <?= $content ?>
</article>
