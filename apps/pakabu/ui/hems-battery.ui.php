<?php
Html::script('/assets/pakabu/hems-battery.js');
?>
<section class="hems-widget hems-battery uk-card uk-card-small uk-card-body" aria-label="Hausbatterie">
    <h2>Hausbatterie</h2>
    <div class="battery-soc">– %</div>
    <div class="battery-case" role="img" aria-label="Ladestand unbekannt">
        <?php for ($cell = 20; $cell >= 1; $cell--): ?>
            <span></span>
        <?php endfor; ?>
    </div>
    <div class="battery-power uk-flex uk-flex-column uk-flex-middle">
        <div class="uk-flex uk-flex-center uk-flex-middle">
            <span class="battery-direction" aria-hidden="true"></span>
            <strong>– W</strong>
        </div>
        <div class="battery-remaining" hidden></div>
    </div>
</section>
