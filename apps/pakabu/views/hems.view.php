<div class="uk-grid-small uk-grid-match" uk-grid>
    <div class="uk-width-1-1 uk-width-5-6@m">
        <?= View::ui('hems-energy') ?>
    </div>
    <div class="uk-width-1-1 uk-width-1-6@m">
        <?= View::ui('hems-battery') ?>
    </div>
</div>
<div class="hems-secondary uk-grid-small uk-grid-match" uk-grid>
    <div class="uk-width-1-1 uk-width-1-2@s uk-width-1-4@m">
        <?= View::ui('hems-placeholder', ['label' => 'Carport & Wallbox', 'icon' => 'car']) ?>
    </div>
    <div class="uk-width-1-1 uk-width-1-2@s uk-width-1-4@m">
        <?= View::ui('hems-placeholder', ['label' => 'Heizung', 'icon' => 'heat']) ?>
    </div>
    <div class="uk-width-1-1 uk-width-1-2@s uk-width-1-2@m">
        <?= View::ui('hems-placeholder', ['label' => 'Beleuchtung', 'icon' => 'light']) ?>
    </div>
</div>
