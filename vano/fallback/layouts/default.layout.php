<?php
Html::css('/assets/vano/default-layout/default-layout.css');

Html::script('/assets/uikit/uikit.min.js');
Html::script('/assets/uikit/uikit-icons.min.js');

echo View::ui('navbar');
echo View::ui('sidebar');

?>

<div class="va-main">
    <div class="va-content">
        <?= $layout['content'] ?>
    </div>

    <?= View::ui('footer') ?>

</div>