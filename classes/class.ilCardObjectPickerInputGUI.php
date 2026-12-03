<?php

/**
 * Object select with a custom dropdown (type pills, search, indented tree).
 * The native <select> is kept (hidden by js/card_picker.js): it holds the value, so ilPropertyFormGUI
 * validation, the posted value and the scripts listening to select[name=card_ref_id] keep working.
 * Without javascript the native select stays visible.
 */
class ilCardObjectPickerInputGUI extends ilSelectInputGUI
{
    /** @var array[] objects in tree order: ref_id, parent, depth, title, type, type_label, icon, date */
    private array $items = [];
    private array $labels = [];

    public function setItems(array $items) : void
    {
        $this->items = $items;
    }

    public function setLabels(array $labels) : void
    {
        $this->labels = $labels;
    }

    public function render($a_mode = "") : string
    {
        $config = json_encode(
            ["items" => $this->items, "labels" => $this->labels],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return parent::render($a_mode)
            . '<div class="card-picker" data-card-picker="' . htmlspecialchars($this->getFieldId(), ENT_QUOTES, 'UTF-8') . '">'
            . '<script type="application/json" class="card-picker_data">' . $config . '</script>'
            . '</div>';
    }
}
