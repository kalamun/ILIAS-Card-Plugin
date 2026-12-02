<?php

/**
 * Test Page Component plugin
 * @author Roberto Pasini <bonjour@kalamun.net>
 */
class ilCardPlugin extends ilPageComponentPlugin
{
    /** reference counts of the thumbnails, read once per request for onClone() (copy of many pages) */
    private static ?array $thumbnail_refs = null;

    /**
     * Get plugin name
     * @return string
     */
    public function getPluginName() : string
    {
        return "Card";
    }

    /**
     * Check if parent type is valid
     */
    public function isValidParentType(string $a_parent_type) :  bool
    {
        // test with all parent types
        return true;
    }


    public function getCssFiles(string $a_mode) : array
    {
        // ilPCPlugged::getCssFiles() prepends getRelativeDirectory() (the plugin path relative
        // to the web root public/, e.g. "Customizing/global/plugins/Services/COPage/PageComponent/Card")
        // to every path that does not contain "//", so a path relative to the plugin directory is enough.
        return ["css/card.css"];
    }

    /**
     * CON-03: the page content is copied (page copy, copy of a course or object, paste in the page editor).
     * The copy gets its own thumbnail file instead of sharing the one of the original card.
     */
    public function onClone(array &$a_properties, string $a_plugin_version) : void
    {
        $file_id = (int) ($a_properties['thumbnail'] ?? 0);
        if ($file_id <= 0) {
            return;
        }
        if (!self::isThumbnailFile($file_id)) {
            // the file is gone (deleted card, import): the card falls back to the tile image
            $a_properties['thumbnail'] = "";
            return;
        }

        // paste after a cut: no page holds the card any more, it keeps its own file
        if (self::$thumbnail_refs === null) {
            self::$thumbnail_refs = self::readThumbnailReferences();
        }
        if (empty(self::$thumbnail_refs[$file_id])) {
            self::$thumbnail_refs[$file_id] = 1;
            return;
        }

        try {
            $file = new ilObjFile($file_id, false);
            $copy = $file->cloneObject(0, 0, true);
            if ($copy instanceof ilObjFile) {
                $copy->setMode(ilObjFile::MODE_FILELIST);
                $copy->update();
                $a_properties['thumbnail'] = (string) $copy->getId();
            }
        } catch (Throwable $e) {
            // the original file stays shared: it is never changed nor deleted while another card uses it
            ilLoggerFactory::getRootLogger()->warning("Card: thumbnail " . $file_id . " not copied: " . $e->getMessage());
        }
    }

    /**
     * CON-03: after the copy of a container, a card targeting an object copied in the same operation
     * targets the copy. Otherwise it keeps its target.
     */
    public function afterRepositoryCopy(array &$a_properties, array $mapping, int $source_ref_id, string $a_plugin_version) : void
    {
        $old_ref_id = (int) ($a_properties['ref_id'] ?? 0);
        if ($old_ref_id > 0 && !empty($mapping[$old_ref_id]) && (int) $mapping[$old_ref_id] > 0) {
            $a_properties['ref_id'] = (string) (int) $mapping[$old_ref_id];
        }
    }

    /**
     * CON-03: the card (or its page) is deleted: its thumbnail file is deleted when no other card uses it.
     * A cut (move operation) keeps the file: the card comes back with the paste.
     */
    public function onDelete(array $a_properties, string $a_plugin_version, bool $move_operation = false) : void
    {
        $file_id = (int) ($a_properties['thumbnail'] ?? 0);
        if ($move_operation || $file_id <= 0) {
            return;
        }
        // the stored page still holds the deleted card when onDelete() is called
        self::deleteThumbnailIfUnused($file_id, 1);
    }

    /**
     * Is $file_id a file object outside the repository tree (thumbnail created by the card)?
     */
    public static function isThumbnailFile(int $file_id) : bool
    {
        return $file_id > 0
            && ilObject::_lookupType($file_id) === "file"
            && count(ilObject::_getAllReferences($file_id)) === 0;
    }

    /**
     * Number of cards using each thumbnail file, in every stored page (all languages), [file_id => count].
     * With $file_id, only the pages that may hold this file are read.
     */
    public static function readThumbnailReferences(int $file_id = 0) : array
    {
        global $DIC;
        $db = $DIC->database();

        $pattern = '%Name="thumbnail">' . ($file_id > 0 ? $file_id . '<' : '') . '%';
        $set = $db->query(
            "SELECT content FROM page_object WHERE " . $db->like("content", "clob", '%PluginName="Card"%', false)
            . " AND " . $db->like("content", "clob", $pattern, false)
        );

        $refs = [];
        while ($row = $db->fetchAssoc($set)) {
            preg_match_all('#<Plugged\b[^>]*\bPluginName="Card"[^>]*>(.*?)</Plugged>#s', (string) $row['content'], $cards);
            foreach ($cards[1] as $card) {
                // the last property wins, as when ILIAS reads the properties (the page importer of
                // ILIAS 11 leaves the old properties before the new ones)
                preg_match_all('#<PluggedProperty Name="thumbnail"(?:/>|>\s*(\d*)\s*</PluggedProperty>)#', $card, $m);
                $thumbnail = (int) (end($m[1]) ?: 0);
                if ($thumbnail > 0) {
                    $refs[$thumbnail] = ($refs[$thumbnail] ?? 0) + 1;
                }
            }
        }
        return $refs;
    }

    /**
     * Delete a thumbnail file when at most $allowed_refs stored cards still use it (the card being
     * deleted or changed). Files in the repository tree are never deleted.
     */
    public static function deleteThumbnailIfUnused(int $file_id, int $allowed_refs = 0) : bool
    {
        if (!self::isThumbnailFile($file_id)) {
            return false;
        }
        if ((self::readThumbnailReferences($file_id)[$file_id] ?? 0) > $allowed_refs) {
            return false;
        }
        try {
            (new ilObjFile($file_id, false))->delete();
            self::$thumbnail_refs = null;
            return true;
        } catch (Throwable $e) {
            ilLoggerFactory::getRootLogger()->warning("Card: thumbnail " . $file_id . " not deleted: " . $e->getMessage());
            return false;
        }
    }
}
