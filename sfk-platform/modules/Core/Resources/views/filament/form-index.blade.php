{{--
    Above an app's entry form (HasAppChrome::isEntryForm(); styles in core::filament.form-styles):
    - the index of the form's sections: a chip per section heading, which scrolls to it; the section in view is marked.
      Built in the browser from the headings (sfkFormIndex), so every app's layout gets it as it is; shown from 3
      sections on, on forms taller than the window. wire:ignore: Livewire's redraws of the form leave it alone;
    - the title band of the form's sheet (HasAppChrome::entryFormHead(): 受注入力 · 新規 / 編集), the top of the sheet
      the form's sections continue.
    @var array{title: string, mode: string} $head
--}}
<nav class="sfk-form-index" aria-label="入力項目の目次" x-data="sfkFormIndex" x-show="long && items.length >= 3" x-cloak wire:ignore>
    <template x-for="(item, i) in items" :key="i">
        <button type="button" class="sfk-form-index-item" x-on:click="go(i)" x-bind:class="{ 'is-active': active === i }"
            x-bind:aria-current="active === i ? 'location' : null" x-text="item.label"></button>
    </template>
</nav>
<header class="sfk-form-head">
    <h2 class="sfk-form-head-title">{{ $head['title'] }}</h2>
    <span class="sfk-form-head-mode">{{ $head['mode'] }}</span>
</header>
