<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-date-nav :mode="$getMode()" :value="$getState()" :clearable="$isClearable()" :label="$getLabel()"
                :bind="'$wire.'.$applyStateBindingModifiers('$entangle(\''.$getStatePath().'\')')" />
</x-dynamic-component>
