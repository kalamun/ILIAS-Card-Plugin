<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

/**
 * Test Page Component GUI
 * @author            Roberto Pasini <bonjour@kalamun.net>
 * @ilCtrl_isCalledBy ilCardPluginGUI: ilPCPluggedGUI
 * @ilCtrl_isCalledBy ilCardPluginGUI: ilUIPluginRouterGUI
 */
class ilCardPluginGUI extends ilPageComponentPluginGUI
{
    protected ilLanguage $lng;
    protected ilCtrl $ctrl;
    protected ilGlobalTemplateInterface $tpl;
    protected ilTree $tree;
    protected ilObjectService $object;
    protected ilObjUser $user;
    protected ilRbacSystem $rbac;
    protected ilAccessHandler $access;

    /** commands that write data: accepted only in a POST checked by ilCtrl's CSRF token (SEC-ALL-01) */
    private const WRITE_COMMANDS = ["create", "create_plug", "save", "update"];

    /** learning progress of the current user, read once per object and per request (PERF-11) */
    private static array $lp_cache = [];

    public function __construct()
    {
        global $DIC;

        parent::__construct();

        $this->lng = $DIC->language();
        $this->ctrl = $DIC->ctrl();
        $this->tpl = $DIC['tpl'];
        $this->tree = $DIC->repositoryTree();
        $this->object = $DIC->object();
        $this->user = $DIC['ilUser'];
        $this->rbac = $DIC->rbac()->system();
        $this->access = $DIC->access();
    }

    /**
     * Escape a value for HTML text and attributes (SEC-CRD-01, SEC-ALL-03).
     * The page XSL hands the properties to getElementHTML() with &, < and > already turned into
     * entities (but not the quotes): existing entities are kept so "A &amp; B" is not shown as "&amp;".
     */
    private static function esc($value) : string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);
    }

    /**
     * Escape an URL built by ILIAS (ilCtrl link, goto.php, tile image) for an attribute
     */
    private static function escUrl($value) : string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * True when the request is a POST that went through ilCtrl's CSRF check.
     * For this class (no ilCtrlSecurityInterface), ilCtrl validates the token only when cmd=post,
     * which is what the form action of ilPropertyFormGUI uses.
     */
    private function isCheckedPost() : bool
    {
        global $DIC;
        if ($DIC->http()->request()->getMethod() !== "POST") {
            return false;
        }
        $query = $DIC->http()->wrapper()->query();
        return $query->has("cmd")
            && $query->retrieve("cmd", $DIC->refinery()->kindlyTo()->string()) === "post";
    }

    /**
     * Execute command
     */
    public function executeCommand() : void
    {
        $next_class = $this->ctrl->getNextClass();

        switch ($next_class) {
            default:
                // perform valid commands
                $cmd = $this->ctrl->getCmd();
                if (in_array($cmd, array("create", "create_plug", "save", "edit", "update", "cancel", "downloadFile"))) {
                    if (in_array($cmd, self::WRITE_COMMANDS) && !$this->isCheckedPost()) {
                        $this->tpl->setOnScreenMessage("failure", $this->lng->txt("permission_denied"), true);
                        $this->returnToParent();
                        return;
                    }
                    $this->$cmd();
                }
                break;
        }
    }

    private static function get_inline_js() : string
    {
        // dciSkin_tabs / dciCourse come from the DciSkin plugin: without it, no mandatory pre-check
        $root_course = class_exists("dciSkin_tabs") ? dciSkin_tabs::getRootCourse($_GET['ref_id']) : false;
        $mandatory_objects = [];
        if (!empty($root_course) && class_exists("dciCourse")) {
            $mandatory_objects = dciCourse::get_mandatory_objects($root_course['obj_id']);
        }
        
        ob_start();
        ?>
        <script>
            window.addEventListener('DOMContentLoaded', () => {
                const fieldObject = document.querySelector('select[name=card_ref_id]');
                const fieldMandatory = document.querySelector('input[name=card_mandatory]');
    
                const updateMandatory = () => {
                    const mandatoryObjects = <?= json_encode($mandatory_objects); ?>;
                    
                    if (fieldObject && fieldMandatory && Array.isArray(mandatoryObjects)) {
                        fieldMandatory.checked = mandatoryObjects.some(obj => String(obj.ref_id) === fieldObject.value);
                    }
                }
    
                updateMandatory();
                fieldObject?.addEventListener('change', updateMandatory);
            });
        </script>
        <?php
        return ob_get_clean();
    }

    /**
     * Create
     */
    public function insert() : void
    {
        $form = $this->initForm(true);

        $html = $form->getHTML();
        $html .= self::get_inline_js();

        $this->tpl->setContent($html);
    }

    /**
     * Save new pc example element
     */
    public function create() : void
    {
        $form = $this->initForm(true);
        if ($this->saveForm($form, true)) {
            $this->tpl->setOnScreenMessage("success", $this->lng->txt("msg_obj_modified"), true);
            $this->returnToParent();
        }
        $form->setValuesByPost();
        $this->tpl->setContent($form->getHTML() . self::get_inline_js());
    }

    public function edit() : void
    {
        $form = $this->initForm();

        $html = $form->getHTML();
        $html .= self::get_inline_js();

        $this->tpl->setContent($html);
    }

    public function update() : void
    {
        $form = $this->initForm(false);
        if ($this->saveForm($form, false)) {
            $this->tpl->setOnScreenMessage("success", $this->lng->txt("msg_obj_modified"), true);
            $this->returnToParent();
        }
        $form->setValuesByPost();
        $this->tpl->setContent($form->getHTML() . self::get_inline_js());
    }

    /**
     * Init editing form
     */
    protected function initForm(bool $a_create = false) : ilPropertyFormGUI
    {
        $form = new ilPropertyFormGUI();

        $root_course = class_exists("dciSkin_tabs") ? dciSkin_tabs::getRootCourse($_GET['ref_id']) : false;

        $subTree = [];
        if (!empty($root_course['ref_id'])) {
            $subTree = $this->tree->getSubTree($this->tree->getNodeData($root_course['ref_id']));
        }
        
        $tree_data = $this->buildTreeOptions($subTree, (int) ($root_course['ref_id'] ?? 0));

        // choose object
        // custom dropdown (type pills, search, tree) over the native select
        require_once __DIR__ . "/class.ilCardObjectPickerInputGUI.php";
        $input_ref_if = new ilCardObjectPickerInputGUI($this->lng->txt("object"), "card_ref_id");
        $input_ref_if->setRequired(true);
        $input_ref_if->setOptions($tree_data["options"]);
        $input_ref_if->setItems($tree_data["items"]);
        $input_ref_if->setLabels([
            "search" => $this->plugin->txt("search"),
            "filter_by_type" => $this->plugin->txt("filter_by_type"),
            "all_types" => $this->plugin->txt("all_types"),
            "no_matching_objects" => $this->plugin->txt("no_matching_objects"),
            "objects_shown" => $this->plugin->txt("objects_shown"),
        ]);
        $this->tpl->addCss($this->plugin->getDirectory() . "/css/card_picker.css");
        $this->tpl->addJavaScript($this->plugin->getDirectory() . "/js/card_picker.js");
        $form->addItem($input_ref_if);

        // thumbnail
        $thumbnail = new ilImageFileInputGUI($this->lng->txt("thumbnail"), 'card_thumbnail');
        $thumbnail->setAllowDeletion(true);
        $thumbnail->setRequired(false);

        $form->addItem($thumbnail);
        
        // title
        $input_title = new ilTextInputGUI($this->lng->txt("title"), 'card_title');
        $input_title->setMaxLength(255);
        $input_title->setSize(40);
        $input_title->setRequired(false);
        $form->addItem($input_title);
        
        // description
        $input_description = new ilTextInputGUI($this->lng->txt("description"), 'card_description');
        $input_description->setMaxLength(255);
        $input_description->setSize(40);
        $input_description->setRequired(false);
        $form->addItem($input_description);

        // dates
        $starting_date = new ilDateTimeInputGUI($this->plugin->txt("starting_date"), 'card_starting_date');
        $starting_date->setShowTime(true);
        $starting_date->setRequired(false);
        $form->addItem($starting_date);

        $ending_date = new ilDateTimeInputGUI($this->plugin->txt("ending_date"), 'card_ending_date');
        $ending_date->setShowTime(true);
        $ending_date->setRequired(false);
        $form->addItem($ending_date);

        $duration = new ilDurationInputGUI($this->plugin->txt("duration"), 'card_duration');
        $duration->setShowDays(true);
        $duration->setRequired(false);
        $form->addItem($duration);

        // type
        $select_type = new ilSelectInputGUI($this->plugin->txt("card_type"));
        $select_type->setPostVar("card_type");
        $select_type->setOptions(["" => $this->plugin->txt("auto"), "web_step1" => $this->plugin->txt("web_step1"), "web_step2" => $this->plugin->txt("web_step2")]);
        $select_type->setRequired(false);
        $form->addItem($select_type);

        // layout
        $select_layout = new ilSelectInputGUI($this->plugin->txt("layout"));
        $select_layout->setPostVar("card_layout");
        $select_layout->setOptions(["square" => $this->plugin->txt("square"), "wide" => $this->plugin->txt("wide")]);
        $select_layout->setRequired(true);
        $form->addItem($select_layout);

        // mandatory
        $input_mandatory = new ilCheckboxInputGUI($this->plugin->txt("mandatory"), 'card_mandatory');
        $input_mandatory->setRequired(false);
        // the checkbox changes the learning progress of the course: only for who may edit it (SEC-CRD-03)
        if (!$this->canEditCourseLP($root_course)) {
            $input_mandatory->setDisabled(true);
            $input_mandatory->setInfo($this->plugin->txt("mandatory_no_lp_permission"));
        }
        $form->addItem($input_mandatory);
        
        // save and cancel commands
        if ($a_create) {
            $this->addCreationButton($form);
            $form->addCommandButton("cancel", $this->lng->txt("cancel"));
            $form->setTitle($this->plugin->getPluginName());
        } else {
            $prop = $this->getProperties();
            $input_ref_if->setValue($prop['ref_id']);
            $input_title->setValue($prop['title']);
            $input_description->setValue($prop['description']);
            $starting_date->setDate(new ilDateTime($prop['starting_date'], IL_CAL_DATETIME));
            $ending_date->setDate(new ilDateTime($prop['ending_date'], IL_CAL_DATETIME));
            $duration->setDays(floor(intval(explode(":", $prop['duration'])[0])/24));
            $duration->setHours(intval(explode(":", $prop['duration'])[0])%24);
            $duration->setMinutes(intval(explode(":", $prop['duration'])[1]));
            $select_layout->setValue($prop['layout']);
            $select_type->setValue($prop['type']);

            // the file may be gone (deleted card restored from the page history, import): no image then
            if (!empty($prop['thumbnail']) && ilObject::_lookupType((int) $prop['thumbnail']) === "file") {
                $fileObj = new ilObjFile((int) $prop['thumbnail'], false);
                if (!empty($fileObj)) {
                    $_SESSION[__CLASS__]['allowedFiles'][$fileObj->getId()] = true;
                    $this->ctrl->setParameter($this, 'id', $fileObj->getId());
                    $image_url = $this->ctrl->getLinkTargetByClass(array('ilUIPluginRouterGUI', 'ilCardPluginGUI'), 'downloadFile');
                    $thumbnail->setImage($image_url);
                }
            }

            $form->addCommandButton("update", $this->lng->txt("save"));
            $form->addCommandButton("cancel", $this->lng->txt("cancel"));
            $form->setTitle($this->plugin->getPluginName());
        }

        $form->setFormAction($this->ctrl->getFormAction($this));
        return $form;
    }

    /**
     * Objects of the course in tree order (each object follows its parent, siblings sorted alphabetically).
     * Returns the options of the native select (indented text, escaped: ilSelectInputGUI prints it as HTML)
     * and the items for the custom dropdown (js/card_picker.js).
     * @return array{options: array, items: array}
     */
    private function buildTreeOptions(array $sub_tree, int $root_ref_id) : array
    {
        $children = [];
        $root = null;
        foreach ($sub_tree as $node) {
            if ((int) $node['ref_id'] === $root_ref_id) {
                $root = $node;
                continue;
            }
            $children[(int) $node['parent']][] = $node;
        }

        $type_cache = [];
        $type_info = function (string $type) use (&$type_cache) : array {
            if (!isset($type_cache[$type])) {
                $label = $this->lng->exists("obj_" . $type) ? $this->lng->txt("obj_" . $type) : "";
                if ($label === "" && class_exists("ilObjectPlugin")) {
                    try {
                        $label = (string) ilObjectPlugin::lookupTxtById($type, "obj_" . $type);
                    } catch (Throwable $e) {
                        $label = "";
                    }
                }
                $type_cache[$type] = [
                    "label" => $label !== "" ? $label : $type,
                    "icon" => (string) ilObject::_getIcon(0, "tiny", $type),
                ];
            }
            return $type_cache[$type];
        };

        $options = [];
        $items = [];
        $add = function (array $node, int $depth) use (&$options, &$items, $type_info) : void {
            $info = $type_info((string) $node['type']);
            $label = $node['title'] . " (" . $node['type'] . " / " . $node['last_update'] . ")";
            $options[$node['ref_id']] = ($depth > 0 ? str_repeat("&nbsp;&nbsp;&nbsp;&nbsp;", $depth - 1) . "&nbsp;&nbsp;└&nbsp;" : "")
                . self::esc($label);
            $items[] = [
                "ref_id" => (int) $node['ref_id'],
                "parent" => (int) $node['parent'],
                "depth" => $depth,
                "title" => (string) $node['title'],
                "type" => (string) $node['type'],
                "type_label" => $info["label"],
                "icon" => $info["icon"],
                "date" => substr((string) $node['last_update'], 0, 10),
            ];
        };

        if ($root !== null) {
            $add($root, 0);
        }

        $walk = function (int $parent_ref_id, int $level) use (&$walk, $children, $add) : void {
            $nodes = $children[$parent_ref_id] ?? [];
            usort($nodes, fn($a, $b) => strnatcasecmp((string) $a['title'], (string) $b['title']));
            foreach ($nodes as $node) {
                $add($node, $level);
                $walk((int) $node['ref_id'], $level + 1);
            }
        };
        $walk($root_ref_id, 1);

        return ["options" => $options, "items" => $items];
    }

    protected function saveForm(ilPropertyFormGUI $form, bool $a_create) : bool
    {
        if ($form->checkInput()) {
            /** @var ilImageFileInputGUI $thumbnail_input */
            $thumbnail_input = $form->getItemByPostVar('card_thumbnail');
            // SEC-CRD-05: the uploaded file must be a GIF, JPEG or PNG image, not only have the extension
            if (!empty($_FILES["card_thumbnail"]["name"])) {
                $tmp_name = (string) ($_FILES["card_thumbnail"]["tmp_name"] ?? "");
                $image_info = ($tmp_name !== "" && is_uploaded_file($tmp_name)) ? @getimagesize($tmp_name) : false;
                if ($image_info === false || !in_array($image_info[2], [IMAGETYPE_GIF, IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                    $thumbnail_input->setAlert($this->lng->txt("form_msg_file_wrong_file_type"));
                    $this->tpl->setOnScreenMessage("failure", $this->lng->txt("form_input_not_valid"));
                    return false;
                }
            }

            $properties = $this->getProperties();

            $properties['ref_id'] = $form->getInput('card_ref_id');
            $properties['title'] = $form->getInput('card_title');
            $properties['description'] = $form->getInput('card_description');
            $properties['type'] = $form->getInput('card_type');
            $properties['layout'] = $form->getInput('card_layout');
            $properties['starting_date'] = $form->getInput('card_starting_date');
            $properties['ending_date'] = $form->getInput('card_ending_date');
            $duration = $form->getInput('card_duration');
            $properties['duration'] = (intval($duration["dd"])*24 + intval($duration["hh"])) . ':' . intval($duration["mm"]);

            $mandatory = $form->getInput('card_mandatory');
            $root_course = class_exists("dciSkin_tabs") ? dciSkin_tabs::getRootCourse($_GET['ref_id']) : false;

            // SEC-CRD-03 / CON-17: only with edit_learning_progress on the course, through the LP API
            if (!empty($root_course['obj_id']) && $this->canEditCourseLP($root_course)) {
                $this->updateMandatoryObject((int) $root_course['obj_id'], (int) $properties['ref_id'], !empty($mandatory));
            }

            // CON-03 / SEC-CRD-04: a new image always gets a new file (the old one may be shared with copies
            // made before 0.1.2); the old file is deleted once the page is saved, if no other card uses it
            $old_thumbnail = (int) ($properties['thumbnail'] ?? 0);
            $new_file = null;
            if (!empty($_FILES["card_thumbnail"]["name"])) {
                $new_file = new ilObjFile(0, false);
                $new_file->setType("file");
                $new_file->setTitle($_FILES["card_thumbnail"]["name"]);
                $new_file->setDescription("");
                $new_file->setFileName($_FILES["card_thumbnail"]["name"]);
                $new_file->setMode(ilObjFile::MODE_FILELIST);
                $new_file->create();

                // upload file to filesystem
                if ($_FILES["card_thumbnail"]["tmp_name"] !== "") {
                    $new_file->getUploadFile(
                        $_FILES["card_thumbnail"]["tmp_name"],
                        $_FILES["card_thumbnail"]["name"]
                    );
                }

                $properties['thumbnail'] = $new_file->getId();
            } elseif ($thumbnail_input->getDeletionFlag()) {
                // "delete" checkbox of the image field (was ignored)
                $properties['thumbnail'] = "";
            }

            if ($a_create) {
                $saved = $this->createElement($properties);
            } else {
                $saved = $this->updateElement($properties);
            }

            if (!$saved && $new_file !== null) {
                ilCardPlugin::deleteThumbnailIfUnused($new_file->getId());
            }
            if ($saved && $old_thumbnail > 0 && (int) $properties['thumbnail'] !== $old_thumbnail) {
                ilCardPlugin::deleteThumbnailIfUnused($old_thumbnail);
            }
            return $saved;
        }

        return false;
    }

    /**
     * May the current user change the learning progress settings of the course? (SEC-CRD-03)
     */
    private function canEditCourseLP($root_course) : bool
    {
        return !empty($root_course['ref_id'])
            && $this->access->checkAccess("edit_learning_progress", "", (int) $root_course['ref_id']);
    }

    /**
     * Add or remove an object from the course's LP collection, through the ILIAS LP API (CON-17).
     * As before, a course whose LP is not a collection yet is switched to "collection of objects"
     * when an object is set mandatory, but the editor is now told about it; an objective-based
     * course is never changed.
     * The mode stored for the course is used (as DciSkin's dciCourse does), not ilObjectLP's current
     * mode, which is "deactivated" while the learning progress is switched off globally.
     */
    private function updateMandatoryObject(int $course_obj_id, int $ref_id, bool $mandatory) : void
    {
        if (empty($ref_id)) {
            return;
        }

        $olp = ilObjectLP::getInstance($course_obj_id);
        $mode = ilLPObjSettings::_lookupDBMode($course_obj_id);

        if ($mandatory) {
            // same list as the LP screen of the course: other entries would be dropped by ILIAS
            $course_ref_ids = ilObject::_getAllReferences($course_obj_id);
            $possible = (new ilLPCollectionOfRepositoryObjects(0, ilLPObjSettings::LP_MODE_COLLECTION))
                ->getPossibleItems((int) end($course_ref_ids));
            if (!in_array($ref_id, $possible)) {
                $this->tpl->setOnScreenMessage("info", $this->plugin->txt("mandatory_not_possible"), true);
                return;
            }
        }

        if ($mode !== ilLPObjSettings::LP_MODE_COLLECTION) {
            if (!$mandatory) {
                return;
            }
            if ($mode === ilLPObjSettings::LP_MODE_OBJECTIVES
                || !in_array(ilLPObjSettings::LP_MODE_COLLECTION, $olp->getValidModes())) {
                $this->tpl->setOnScreenMessage("info", $this->plugin->txt("mandatory_lp_mode_kept"), true);
                return;
            }
            $settings = new ilLPObjSettings($course_obj_id);
            $settings->setMode(ilLPObjSettings::LP_MODE_COLLECTION);
            $settings->update(false);
            $olp->resetCaches();
            $this->tpl->setOnScreenMessage("info", $this->plugin->txt("mandatory_lp_mode_switched"), true);
        }

        $collection = new ilLPCollectionOfRepositoryObjects($course_obj_id, ilLPObjSettings::LP_MODE_COLLECTION);
        if ($mandatory) {
            // an entry left by another LP mode is seen as assigned by ILIAS, which then writes
            // nothing: convert it to the collection mode, as dciCourse::update_mandatory_object() did
            // (DciSkin and the dashboard only read the entries with lpmode = collection)
            global $DIC;
            $db = $DIC->database();
            $db->manipulateF(
                "UPDATE ut_lp_collections SET lpmode = %s WHERE obj_id = %s AND item_id = %s AND lpmode <> %s",
                ['integer', 'integer', 'integer', 'integer'],
                [ilLPObjSettings::LP_MODE_COLLECTION, $course_obj_id, $ref_id, ilLPObjSettings::LP_MODE_COLLECTION]
            );
            $collection->activateEntries([$ref_id]);
        } else {
            $collection->deactivateEntries([$ref_id]);
        }

        if ($olp->isActive()) {
            ilLPStatusWrapper::_refreshStatus($course_obj_id);
        }
    }

    /**
     * Cancel
     */
    public function cancel()
    {
        $this->returnToParent();
    }

    private function getLabelFromPercent($lp_percent) {
        if (empty($lp_percent)) return 'not_started';
        if ($lp_percent == 100) return 'completed';
        return 'in_progress';
    }

    /**
     * Get HTML for element
     * @param string    page mode (edit, presentation, print, preview, offline)
     * @return string   html code
     */
    public function getElementHTML(string $a_mode, array $a_properties, string $a_plugin_version) : string
    {
        $ref_id = (int) ($a_properties['ref_id'] ?? 0);
        $obj = ilObjectFactory::getInstanceByRefId($ref_id, false);
        if (empty($obj)) {
            // SEC-CRD-06: target deleted, or cleared by the import: shown to the editor only
            return $a_mode === "edit" ? "Invalid object (Ref id: " . $ref_id . ")" : "";
        }

        // SEC-CRD-02: nothing about an object the reader may not see (title, description, image, link)
        if (!$this->access->checkAccess("visible", "", $ref_id)) {
            if ($a_mode === "edit") {
                return '<div class="kalamun-card kalamun-card_no-access">'
                    . self::esc($this->lng->txt("msg_no_perm_read") . " (Ref id: " . $ref_id . ")")
                    . '</div>';
            }
            return "";
        }

        $obj_id = $obj->getId();
        $type = $obj->getType();
        $title = !empty($a_properties['title']) ? $a_properties['title'] : $obj->getTitle();
        $description = !empty($a_properties['description']) ? $a_properties['description'] : $obj->getDescription();
        $content_type = !empty($a_properties['type']) ? $a_properties['type'] : "";
        $layout = !empty($a_properties['layout']) ? $a_properties['layout'] : "square";
        $starting_date = !empty($a_properties['starting_date']) ? $a_properties['starting_date'] : false;
        $ending_date = !empty($a_properties['ending_date']) ? $a_properties['ending_date'] : false;
        $duration = !empty($a_properties['duration']) ? explode(":", $a_properties['duration']) : false;

        // SEC-CRD-02: ilAccess (RBAC, availability, preconditions) instead of the raw RBAC check; no link without "read"
        $user_has_access = $this->access->checkAccess("read", "", $ref_id);
        $status = (($type !== "file" && $obj->getOfflineStatus()) || !$user_has_access) ? 'offline' : 'online';

        $starting_date_timestamp = false;
        if (!empty($starting_date)) {
            $date = DateTime::createFromFormat('Y-m-d H:i:s', $starting_date);
            $starting_date_timestamp = $date->getTimestamp();
        }

        $ending_date_timestamp = false;
        if (!empty($ending_date)) {
            $date = DateTime::createFromFormat('Y-m-d H:i:s', $ending_date);
            $ending_date_timestamp = $date->getTimestamp();
            if ($ending_date_timestamp < $starting_date_timestamp) $ending_date_timestamp = $starting_date_timestamp;
        }

        // thumbnail
        $tile_image_path = "";
        $tile_image_exists = false;
        // the file may be gone (deleted card restored from the page history, import): tile image then
        if (!empty($a_properties['thumbnail']) && ilObject::_lookupType((int) $a_properties['thumbnail']) === "file") {
            $fileObj = new ilObjFile((int) $a_properties['thumbnail'], false);
            if (!empty($fileObj)) {
                $_SESSION[__CLASS__]['allowedFiles'][$fileObj->getId()] = true;
                $this->ctrl->setParameter($this, 'id', $fileObj->getId());
                $tile_image_path = $this->ctrl->getLinkTargetByClass(array('ilUIPluginRouterGUI', 'ilCardPluginGUI'), 'downloadFile');
                $tile_image_exists = !empty($tile_image_path);
            }
        }

        if (empty($tile_image_exists)) {
            // ILIAS 11: \ILIAS\Object\ilObjectDIC is gone, object properties are reached through the object itself
            $tile_image = $obj->getObjectProperties()->getPropertyTileImage()->getTileImage();
            $tile_image_path = $tile_image !== null ? $tile_image->getSrcUrlForLegacyForm() : "";
            $tile_image_exists = !empty($tile_image_path);
        }


        // learning progress
        // ILIAS 11: ilMDEducational is gone, the typical learning time is read through the LOM service
        global $DIC;
        $lom = $DIC->learningObjectMetadata();
        $typical_learning_time = $lom->dataHelper()->durationToSeconds(
            $lom->read($obj_id, $obj_id, $type, $lom->paths()->firstTypicalLearningTime())
                ->firstData($lom->paths()->firstTypicalLearningTime())
                ->value()
        );

        $permalink = "";
        if ($type == "lm") {
            $this->ctrl->setParameterByClass("ilLMPresentationGUI", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilLMPresentationGUI", "resume");
            //$permalink = "/ilias.php?baseClass=ilLMPresentationGUI&ref_id=" . $ref_id . "&cmd=resume";
        } elseif ($type == "file") {
            $permalink = "/goto.php?target=file_" . $ref_id . "_download";
        } elseif ($type == "sahs") {
            $this->ctrl->setParameterByClass("ilSAHSPresentationGUI", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilSAHSPresentationGUI", "");
            //$permalink = "/ilias.php?baseClass=ilSAHSPresentationGUI&ref_id=" . $ref_id . "";
        } elseif ($type == "htlm") {
            $this->ctrl->setParameterByClass("ilHTLMPresentationGUI", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilHTLMPresentationGUI", "view");
            //$permalink = "/ilias.php?baseClass=ilHTLMPresentationGUI&ref_id=" . $ref_id . "";
        } elseif ($type == "tst") {
            $this->ctrl->setParameterByClass("ilobjtestgui", "ref_id", $ref_id);
            $permalink = $this->getTestLaunchLink($obj, $ref_id);
            //$permalink = "/ilias.php?ref_id=133&cmd=infoScreen&cmdClass=ilobjtestgui&cmdNode=wx:rd&baseClass=ilrepositorygui&ref_id=133";
        } elseif ($type == "fold") {
            $this->ctrl->setParameterByClass("ilrepositorygui", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilrepositorygui", "view");
            //$permalink = "/ilias.php?ref_id=" . $ref_id . "&cmd=view&cmdClass=ilrepositorygui&cmdNode=wl&baseClass=ilrepositorygui";
        } elseif ($type == "xjit") {
            $this->ctrl->setParameterByClass("ilObjPluginDispatchGUI", "ref_id", $ref_id);
            $this->ctrl->setParameterByClass("ilObjPluginDispatchGUI", "forwardCmd", "showContents");
            $permalink = $this->ctrl->getLinkTargetByClass("ilObjPluginDispatchGUI", "forward");
            ///ilias.php?baseClass=ilObjPluginDispatchGUI&cmd=forward&ref_id=102&forwardCmd=showContents
        } elseif ($type == "exc") {
            $this->ctrl->setParameterByClass("ilExerciseHandlerGUI", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilExerciseHandlerGUI", "showOverview");
            ///ilias.php?baseClass=ilExerciseHandlerGUI&ref_id=108&cmd=showOverview
        } elseif ($type == "frm") {
            $this->ctrl->setParameterByClass("ilRepositoryGUI", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilRepositoryGUI", "showThreads");
            ///ilias.php?ref_id=107&cmd=showThreads&cmdClass=ilrepositorygui&cmdNode=wx&baseClass=ilRepositoryGUI
        } elseif ($type == "svy") {
            $this->ctrl->setParameterByClass("ilobjsurveygui", "ref_id", $ref_id);
            $permalink = $this->getSurveyLaunchLink($obj);
            ///ilias.php?baseClass=ilobjsurveygui&cmdNode=qo:18&cmdClass=ILIAS%5CSurvey%5CExecution%5CLaunchGUI&ref_id=101
        } elseif ($type == "lti") {
            $this->ctrl->setParameterByClass("ilrepositorygui", "ref_id", $ref_id);
            // showEmbedded: bare page that auto-submits the LTI launch form (no "Show content" button),
            // so the tool loads directly in the skin's modal iframe, whatever the object's launch method
            $permalink = $this->ctrl->getLinkTargetByClass(["ilRepositoryGUI", "ilObjLTIConsumerGUI", "ilLTIConsumerContentGUI"], \ilLTIConsumerContentGUI::CMD_SHOW_EMBEDDED);
            // https://eformation.dcilabs.fr/ilias.php?baseClass=ilrepositorygui&cmdNode=wy:nv:h1&cmdClass=ilLTIConsumerContentGUI&ref_id=959
        } else {
            $this->ctrl->setParameterByClass("ilrepositorygui", "ref_id", $ref_id);
            $permalink = $this->ctrl->getLinkTargetByClass("ilrepositorygui", "view");
            //$permalink = "/ilias.php?ref_id=87&cmdClass=ilrepositorygui&cmdNode=wm&baseClass=ilrepositorygui";
        }

        if (!empty($starting_date_timestamp) && time() < $starting_date_timestamp - (60 * 10)) {
            $permalink = "";
        } elseif (!empty($ending_date_timestamp) && time() > $ending_date_timestamp + (60 * 10)) {
            $permalink = "";
        }

        /* progress statuses:
        0 = attempt
        1 = in progress;
        2 = completed;
        3 = failed;
         */
        $supported_lp = ilObjectLP::isSupportedObjectType($type);

        if (!$supported_lp) {
            $lp = ['spent_seconds' => 0];
            $lp_percent = 0;
            $lp_completed = false;
            $lp_in_progress = false;
            $lp_failed = false;
            $lp_downloaded = false;
            $has_tests = false;
            $lp_progresses = [];
            $lp_success_status = "unknown";
            $lp_scores = [];
            if ($type === 'xjits') {
                $lp_completed = ilLPStatus::_hasUserCompleted($obj_id, $this->user->getId());
                $lp_percent = ($lp_completed ? 100 : 0);
            }
        } else {
            // PERF-11: one status read instead of three, and each object read once per request
            if (!isset(self::$lp_cache[$obj_id])) {
                $user_id = $this->user->getId();
                $lp_cached = ilLearningProgress::_getProgress($user_id, $obj_id);
                $lp_status_num = ilLPStatus::_lookupStatus($obj_id, $user_id);
                self::$lp_cache[$obj_id] = [
                    "lp" => $lp_cached,
                    "status" => $lp_status_num,
                    "percent" => ($lp_cached['spent_seconds'] ?? 0) < 60 ? 0 : ilLPStatus::_lookupPercentage($obj_id, $user_id),
                    "progresses" => class_exists("dciCourse") ? dciCourse::get_obj_progress($obj_id, $user_id) : [],
                ];
            }
            $lp = self::$lp_cache[$obj_id]["lp"];
            $lp_percent = self::$lp_cache[$obj_id]["percent"];
            $lp_in_progress = self::$lp_cache[$obj_id]["status"] === ilLPStatus::LP_STATUS_IN_PROGRESS_NUM;
            $lp_completed = self::$lp_cache[$obj_id]["status"] === ilLPStatus::LP_STATUS_COMPLETED_NUM;
            $lp_failed = self::$lp_cache[$obj_id]["status"] === ilLPStatus::LP_STATUS_FAILED_NUM;
            $lp_downloaded = ($lp['visits'] ?? 0) > 0 && $type == "file";
            $has_tests = false;
            $lp_success_status = "unknown";
            $lp_scores = [];

            $lp_progresses = [];
            if (class_exists("dciCourse")) {
                $lp_progresses = self::$lp_cache[$obj_id]["progresses"];
                if (count($lp_progresses) > 0) {
                    foreach($lp_progresses as $progress) {
                        if (!empty($progress->c_max)) $has_tests = true;
                        if (!empty($progress->access_count)) $has_tests = true;
                        if ($progress->c_raw == false) continue;
                        $lp_scores[] = round($progress->c_raw);
                        $lp_success_status = $progress->success_status;
                    }
                }
            }
        }
        
        $nice_spent_minutes = str_replace("00:", "", gmdate("H:i",($lp['spent_seconds'] ?? 0))) . " min";
        $nice_learning_time = (!empty($duration[0]) ? $duration[0] . "h " : "") . ($duration[1] ?? 0) . "min";
        
        if( empty( $lp_percent ) && ($lp_completed || $lp_downloaded)) {
            $lp_percent = 100;
        }
        if( empty( $lp_percent ) && !empty($typical_learning_time)) {
            $lp_percent = round(90 / $typical_learning_time * ($lp['spent_seconds'] ?? 0));
        }
        if( empty( $lp_percent ) && $lp_in_progress) {
            $lp_percent = 50;
        }
        if( $has_tests && $lp_completed) {
            $lp_percent = 100;
        }
        if ($lp_percent > 0 && $type == "htlm") {
            $lp_percent = 100;
            $lp_completed = true;
        }
        
        $has_progress = in_array($type, ["lm", "sahs", "file", "htlm", "tst", "copa", "svy", "poll"]);

        // if the auto-evaluation scored 50 (1st part finished), put the pt1 card offline (user can't re-access to the first part)
        if ($content_type == "web_step1" && ($has_progress && $lp_percent >= 50)) $status = 'offline';
        // if the auto-evaluation scored less than 50, put the pt2 card offline (user can't start the second part)
        if ($content_type == "web_step2" && (!$has_progress || $lp_percent < 50)) $status = 'offline';

        if ($type == "grp" && $obj->isRegistrationEnabled()) $status = 'online';

        // LTI: the provider can be withdrawn by the admin independently of the object (ilAccess does not check it),
        // and the launch would end on an "access denied" error
        if ($type == "lti") {
            $provider = $obj instanceof ilObjLTIConsumer ? $obj->getProvider() : null;
            if ($provider === null
                || $provider->getAvailability() == ilLTIConsumeProvider::AVAILABILITY_NONE
                || $provider->getProviderUrl() === '') {
                $status = 'offline';
            }
        }

        $ui_elements = $this->getUIElements($type, $content_type, $status, $permalink, $has_progress, $lp_percent, $lp_completed, $lp_in_progress, $lp_downloaded, $lp_failed, $ending_date_timestamp, $has_tests, $lp_scores);

        ob_start();
        ?>
        <div class="kalamun-card" data-status="<?= self::esc($status); ?>" data-layout="<?= self::esc($layout); ?>" data-type="<?= self::esc($type); ?>" data-content-type="<?= self::esc($content_type); ?>" data-id="<?= (int) $ref_id; ?>" data-has-progress="<?= self::esc($has_progress); ?>" data-lp-percent="<?= self::esc($lp_percent); ?>" data-has-tests="<?= self::esc($has_tests); ?>">
            <?php if ($this->ctrl->getCmd() == "edit") {
                ?><div class="kalamun-card_prevent-link"></div><?php
            } ?>
            <div class="kalamun-card_inner">
                <div class="kalamun-card_image">
                    <?= $typical_learning_time ? '<div class="kalamun-card_learning-time"><span class="icon-clock"></span> ' . self::esc($nice_learning_time) . '</div>' : ''; ?>
                    <?= (!$has_tests && ($lp_completed || $lp_downloaded)) ? '<div class="kalamun-card_status"><span class="icon-done"></span></div>' : ''; ?>
                    <?php
                    if ($has_tests && count($lp_scores) > 0 && ($lp_completed || $lp_failed)) {
                        ?>
                        <div class="kalamun-card_status kalamun-card_scores result-<?= self::esc($lp_success_status); ?>">
                            <?php
                            foreach ($lp_scores as $score) {
                                if ($score == "") continue;
                                ?><span class="score"><?= $this->plugin->txt('score'); ?> <?= $score; ?>%</span><?php
                            }
                            ?>
                            <span class="icon-<?= ($lp_success_status === "passed" ? 'done' : 'close'); ?>"></span>
                        </div>
                        <?php
                    }
                    ?>
                    <?= $ui_elements['progress_bar']; ?>
                    <?= ($status === 'online' && !empty($permalink)) ? '<a href="' . self::escUrl($permalink) . '" title="' . self::esc($title) . '">' : ''; ?>
                        <?= ($tile_image_exists ? '<img src="' . self::escUrl($tile_image_path) . '" class="kalamun-card_thumbnail" />' : '<span class="kalamun-card_thumbnail"></span>'); ?>
                    <?= ($status === 'online' && !empty($permalink)) ? '</a>' : ''; ?>
                </div>
                <div class="kalamun-card_body">
                    <div class="kalamun-card_title">
                        <?= ($status === 'online' && !empty($permalink)) ? '<a href="' . self::escUrl($permalink) . '" title="' . self::esc($title) . '">' : ''; ?>
                            <?= self::esc($title); ?>
                        <?= ($status === 'online' && !empty($permalink)) ? '</a>' : ''; ?>
                    </div>
                    <?php
                    if (!empty($description)) { ?>
                        <div class="kalamun-card_description"><?= self::esc($description); ?></div>
                    <?php }
                    ?>
                    <?php
                    if (!empty($starting_date_timestamp)) { ?>
                        <div class="kalamun-card_timing">
                            <span class="kalamun-card_timing_date">
                                <span class="icon-calendar"></span>
                                <?= date("d F Y", $starting_date_timestamp); ?>
                            </span>
                            <span class="kalamun-card_timing_time">
                                <span class="icon-clock"></span>
                                <?= date("H:i", $starting_date_timestamp); ?>
                                <?php
                                if (!empty($ending_date_timestamp)) {
                                    echo ' <span class="icon-arrow-right"></span> ';
                                    echo date("H:i", $ending_date_timestamp);
                                }
                                ?>
                            </span>
                        </div>
                    <?php }
                    ?>
                    <div class="kalamun-card_cta">
                        <?= ($status === 'online' && !empty($permalink)) ? '<a href="' . self::escUrl($permalink) . '" title="' . self::esc($title) . '">' : ''; ?>
                            <?= $ui_elements["cta"]; ?>
                        <?= ($status === 'online' && !empty($permalink)) ? '</a>' : ''; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
        $html = ob_get_clean();
        return $html;
    }


    /**
     * download file of file lists
     */
    function downloadFile() : void
    {
        $file_id = (int) ($_GET['id'] ?? 0);
        if (!empty($_SESSION[__CLASS__]['allowedFiles'][$file_id]) && ilObject::_lookupType($file_id) === "file") {
            global $DIC;
            $fileObj = new ilObjFile($file_id, false);
            // SEC-CRD-04: serve the image straight from the resource storage. ilObjFile::sendFile()
            // increments the download counter and writes the object at every display of the card.
            $rid = $fileObj->getResourceId() !== "" ? $DIC->resourceStorage()->manage()->find($fileObj->getResourceId()) : null;
            if ($rid !== null) {
                $DIC->resourceStorage()->consume()->inline($rid)->run();
            } else {
                $fileObj->sendFile();
            }
        } else {
            throw new ilException('not allowed');
        }
    }


    /**
     * Link that starts the test player directly (same targets as the launcher of ILIAS' test screen),
     * so the test opens in the skin's modal without the info page in between.
     * The player re-checks by itself read access, participant access, online status, dates,
     * processing time, number of tries, waiting time and password: on failure it redirects
     * to the test screen with a message.
     */
    private function getTestLaunchLink(ilObject $obj, int $ref_id) : string
    {
        $info_link = $this->ctrl->getLinkTargetByClass("ilobjtestgui", "infoScreen");
        if (!$obj instanceof ilObjTest) {
            return $info_link;
        }

        $settings = $obj->getMainSettings();

        // exam conditions must be accepted in the launcher modal of the test screen: the player does not enforce them
        if ($settings->getIntroductionSettings()->getExamConditionsCheckboxEnabled()) {
            return $info_link;
        }

        // the introduction is only displayed on the test screen
        // (checked on the page XML: ilObjTest::getIntroduction() would render the whole page)
        $intro_page_id = $settings->getIntroductionSettings()->getIntroductionPageId();
        if ($settings->getIntroductionSettings()->getIntroductionEnabled()
            && $intro_page_id !== null
            && ilPageObject::_exists('tst', $intro_page_id)
            && str_contains((new ilTestPage($intro_page_id))->getXMLContent(), '<PageContent')) {
            return $info_link;
        }

        global $DIC;
        $test_session = (new ilTestSessionFactory($obj, $DIC->database(), $this->user))->getSession();
        $passes_selector = new ilTestPassesSelector($DIC->database(), $obj);
        $passes_selector->setActiveId($test_session->getActiveId());
        $passes_selector->setLastFinishedPass($test_session->getLastFinishedPass());

        // "use previous answers" is asked in the launcher modal of the test screen, from the 2nd attempt on
        if ($settings->getParticipantFunctionalitySettings()->getUsePreviousAnswerAllowed()
            && $passes_selector->getLastFinishedPass() >= 0) {
            return $info_link;
        }

        $suspended = (count($passes_selector->getExistingPasses()) - count($passes_selector->getClosedPasses())) === 1;
        $player_class = $obj->isFixedTest() ? ilTestPlayerFixedQuestionSetGUI::class : ilTestPlayerRandomQuestionSetGUI::class;

        $this->ctrl->setParameterByClass("ilrepositorygui", "ref_id", $ref_id);
        return $this->ctrl->getLinkTargetByClass(
            ["ilRepositoryGUI", "ilObjTestGUI", $player_class],
            $suspended ? ilTestPlayerCommands::RESUME_PLAYER : ilTestPlayerCommands::INIT_TEST
        );
    }

    /**
     * Link that starts / resumes the survey directly (same targets as the launcher of the survey's start page),
     * so the survey opens in the skin's modal without the start page in between.
     * LaunchGUI::start / resume re-init the code session, then ilSurveyExecutionGUI re-checks by itself
     * the access, the code and the run state: on failure it redirects to the start page with a message.
     * Cases needing the start page (code to enter, appraisee to choose, introduction, nothing to start)
     * keep linking to it.
     */
    private function getSurveyLaunchLink(ilObject $obj) : string
    {
        $launch_class = ["ilobjsurveygui", \ILIAS\Survey\Execution\LaunchGUI::class];
        $launch_link = $this->ctrl->getLinkTargetByClass($launch_class, "launch");
        if (!$obj instanceof ilObjSurvey) {
            return $launch_link;
        }

        // the introduction is only displayed on the start page
        if (trim($obj->getIntroduction()) !== '') {
            return $launch_link;
        }

        try {
            global $DIC;
            $domain = $DIC->survey()->internal()->domain();
            $user_id = $this->user->getId();

            // 360° / self-evaluation modes: the appraisee is chosen on the start page
            if ($domain->modeFeatureConfig($obj->getMode())->usesAppraisees()) {
                return $launch_link;
            }

            if (!$domain->access($obj->getRefId(), $user_id)->canStartSurvey()) {
                return $launch_link;
            }

            // same code resolution as the start page (session code, or the code stored for the user)
            $run_manager = $domain->execution()->run($obj, $user_id);
            $run_manager->initSession();

            // a code must be entered on the start page
            if ($domain->participants()->status($obj, $user_id)->mustEnterCode($run_manager->getCode())) {
                return $launch_link;
            }

            // already completed: the start page shows the message
            if ($run_manager->hasFinished()) {
                return $launch_link;
            }

            return $this->ctrl->getLinkTargetByClass(
                $launch_class,
                $run_manager->hasStarted() ? "resume" : "start"
            );
        } catch (Throwable $e) {
            // e.g. ilWrongSurveyCodeException for an expired code in the session: the start page handles it
            return $launch_link;
        }
    }

    private function getUIElements($type, $content_type, $status, $permalink, $has_progress, $lp_percent, $lp_completed, $lp_in_progress, $lp_downloaded, $lp_failed, $ending_date_timestamp, $has_tests, $lp_scores) : array {
        $output = [
            "progress_bar" => "",
            "cta" => "",
        ];

        /* the class kalamun-card_progress is used to track progress inside the accordions */

        if ($content_type == "web_step1") {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';

            if (!$has_progress || $lp_percent == 0) {
                $output["cta"] = '<div class="kalamun-card_progress"><button>' . $this->plugin->txt("web_start") .' <span class="icon-right"></span></button></div>';
            } elseif ($lp_percent < 50) {
                $output["cta"] = '<div class="kalamun-card_progress"><button>' . $this->plugin->txt("web_inprogress") . ' <span class="icon-right"></span></button></div>';
            } else {
                $output["cta"] = '<div class="kalamun-card_progress"><button class="outlined">' . $this->plugin->txt("web_completed") . '</button></div>';
            }
        }
        elseif ($content_type == "web_step2") {
            if ($has_progress) {
                /* ?><div class="kalamun-card_prgbar"><meter min="0" max="100" value="<?= (max(50, $lp_percent) - 50) * 2; ?>"></meter></div><?php */
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="inprogress">' . $this->plugin->txt('in_progress') . '</div>';
            } else {
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            }
            
            if ($status !== 'online' || !$has_progress || $lp_percent < 50) {
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
                $output["cta"] = '<div class="kalamun-card_progress"><button class="outlined">' . $this->plugin->txt("web_locked") . '</button></div>';
            } elseif ($lp_percent == 50) {
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
                $output["cta"] = '<div class="kalamun-card_progress"><button>' . $this->plugin->txt("web_start") .' <span class="icon-right"></span></button></div>';
            } elseif ($lp_percent < 100) {
                $output["cta"] = '<div class="kalamun-card_progress"><button>' . $this->plugin->txt("web_inprogress") . ' <span class="icon-right"></span></button></div>';
            } else {
                $output["cta"] = '<div class="kalamun-card_progress"><button class="outlined">' . $this->plugin->txt("web_completed") .'</button></div>';
            }
        }
        elseif ($status !== 'online') {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            $output["cta"] = '
                <div class="kalamun-card_main-icon"><svg xmlns="http://www.w3.org/2000/svg" height="24" viewBox="0 -960 960 960" width="24"><path d="M240-80q-33 0-56.5-23.5T160-160v-400q0-33 23.5-56.5T240-640h40v-80q0-83 58.5-141.5T480-920q83 0 141.5 58.5T680-720v80h40q33 0 56.5 23.5T800-560v400q0 33-23.5 56.5T720-80H240Zm240-200q33 0 56.5-23.5T560-360q0-33-23.5-56.5T480-440q-33 0-56.5 23.5T400-360q0 33 23.5 56.5T480-280ZM360-640h240v-80q0-50-35-85t-85-35q-50 0-85 35t-35 85v80Z"/></svg></div>
                <div class="kalamun-card_offline"><button class="outlined">' . $this->plugin->txt('not_available') . '</button></div>
            ';
        }
        elseif (empty($permalink)) {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            $output["cta"] = '<div class="kalamun-card_noprogress"><button class="outlined">' . $this->plugin->txt(time() < $ending_date_timestamp ? 'opens_10_minutes_before' : 'ended') . '</button></div>';
        }
        elseif ($type == "xjit") { // Jitsi
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            $output["cta"] = '<div class="kalamun-card_noprogress"><button>' . $this->plugin->txt('join_call') . ' <span class="icon-right"></span></button></div>';
        }
        elseif (!$has_progress) {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            $output["cta"] = '<div class="kalamun-card_noprogress"><button>' . $this->plugin->txt('open') . ' <span class="icon-right"></span></button></div>';
        }
        elseif (!empty($lp_downloaded)) {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="completed">' . $this->plugin->txt("progress_downloaded") . '</div>';
            $output["cta"] = '<div class="kalamun-card_progress downloaded completed"><button class="outlined">' . $this->plugin->txt('downloaded') . ' <span class="icon-right"></span></button></div>';
        }
        elseif (!empty($lp_completed) && $type == "sahs") { // Scorm
            if ($has_progress && $has_tests && count($lp_scores) > 0) {
                /* ?><div class="kalamun-card_prgbar"><meter min="0" max="100" value="<?= $lp_percent; ?>"></meter></div><?php */
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="' . $this->getLabelFromPercent($lp_percent) . '">' . $this->plugin->txt("progress_" . $this->getLabelFromPercent($lp_percent)) . '</div>';
            } else {
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="completed">' . $this->plugin->txt('progress_finished') . '</div>';
            }
            $output["cta"] = '<div class="kalamun-card_progress completed"><button class="outlined">' . $this->plugin->txt('completed') . ' <span class="icon-right"></span></button></div>';
        }
        elseif (!empty($lp_completed)) {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="completed">' . $this->plugin->txt("progress_finished") . '</div>';
            $output["cta"] = '<div class="kalamun-card_progress completed"><button class="outlined">' . $this->plugin->txt('completed') . ' <span class="icon-right"></span></button></div>';
        }
        elseif (!empty($lp_in_progress)) {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="in_progress">' . $this->plugin->txt("progress_in_progress") . '</div>';
            $output["cta"] = '<div class="kalamun-card_progress in-progress"><button>' . $this->plugin->txt('in_progress') . ' <span class="icon-right"></span></button></div>';
        }
        elseif (!empty($lp_failed)) {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="failed">' . $this->plugin->txt("progress_failed") . '</div>';
            $output["cta"] = '<div class="kalamun-card_progress failed"><button>' . $this->plugin->txt('failed') . ' <span class="icon-right"></span></button></div>';
        }
        elseif ($type == "file") {
            $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            $output["cta"] = '<div class="kalamun-card_progress not-started"><button>' . $this->plugin->txt('download') . ' <span class="icon-right"></span></button></div>';
        }
        else {
            if ($has_progress && $has_tests && count($lp_scores) > 0) {
                /* ?><div class="kalamun-card_prgbar"><meter min="0" max="100" value="<?= $lp_percent; ?>"></meter></div><?php */
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="' . $this->getLabelFromPercent($lp_percent) . '">' . $this->plugin->txt($this->getLabelFromPercent($lp_percent)) . '</div>';
            } else {
                $output["progress_bar"] = '<div class="kalamun-card_prgbar" data-status="empty"></div>';
            }
            $output["cta"] = '<div class="kalamun-card_progress not-started"><button>' . $this->plugin->txt('start') . ' <span class="icon-right"></span></button></div>';
        }

        return $output;
    }
}