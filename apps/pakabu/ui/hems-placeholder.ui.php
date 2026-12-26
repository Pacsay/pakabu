<section class="hems-widget uk-card uk-card-small uk-card-body">
    <h2><?= Html::escape($ui['label']) ?></h2>
    <div class="hems-preview uk-flex uk-flex-center uk-flex-middle">
        <svg viewBox="0 0 120 96" fill="none" stroke="currentColor" stroke-width="2.5"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <?php if ($ui['icon'] === 'battery'): ?>
                <rect x="38" y="12" width="44" height="77" rx="8"/>
                <path d="M51 12V8q0-3 3-3h12q3 0 3 3v4M48 27h24M48 39h24M48 51h24M48 63h24M48 75h24"/>
            <?php elseif ($ui['icon'] === 'car'): ?>
                <path d="M6 22h108M12 22v53M108 22v53M29 70h-6V57q0-7 9-9l7-12q2-3 7-3h25q5 0 7 3l9 12q10 2 10 9v13h-6M45 70h30M33 48h54M26 56l10 2M94 56l-10 2"/>
                <circle cx="37" cy="70" r="8"/><circle cx="83" cy="70" r="8"/>
            <?php elseif ($ui['icon'] === 'heat'): ?>
                <rect x="23" y="40" width="74" height="36" rx="5"/>
                <path d="M32 76v6M88 76v6M35 48v20M45 48v20M55 48v20M65 48v20M75 48v20M85 48v20M43 32c-9-9 10-12 0-22M60 32c-9-9 10-12 0-22M77 32c-9-9 10-12 0-22"/>
            <?php elseif ($ui['icon'] === 'light'): ?>
                <path d="M49 66c0-11-14-14-14-30a25 25 0 0 1 50 0c0 16-14 19-14 30zM50 74h20M54 82h12M60 66V47l-8-8M60 47l8-8"/>
            <?php endif; ?>
        </svg>
    </div>
    <span class="hems-caption uk-text-center">Platzhalter</span>
</section>
