<div>
    <x-activity.category-tags-picker
        :config="$activityTagPickerConfig"
        :category-order="$suggestedTagCategoryKeys"
        :remount-key="'atp-'.($activity_type_id ?? 'none')"
    />
    <x-field-error :messages="$errors->get('tag_ids')" class="mt-2" />
    <x-field-error :messages="$errors->get('new_tags')" class="mt-2" />
    <x-field-error :messages="$errors->get('new_tags.*.label')" class="mt-2" />
    <x-field-error :messages="$errors->get('new_tags.*.category_id')" class="mt-2" />
</div>
