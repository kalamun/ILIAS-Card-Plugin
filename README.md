# ILIAS Card Plugin
This plugin for ILIAS LMS will add the Card block to the page editor.

Copyright (c) 2023 Roberto Pasini <bonjour@kalamun.net>
GPLv3, see LICENSE

Author: Roberto Pasini <bonjour@kalamun.net>

## Install
This is an example plugin with minimal features for the ILIAS PageComponent Plugin Slot.

```
mkdir -p public/Customizing/global/plugins/Services/COPage/PageComponent
cd public/Customizing/global/plugins/Services/COPage/PageComponent
git clone https://github.com/kalamun/ILIAS-Card-Plugin.git Card
```

## Requirements
This plugin can be run on ILIAS 11.x (branch `ilias11`), PHP 8.3+.

The course-related features (object list limited to the current course, "mandatory" checkbox,
SCORM scores) rely on the DciSkin UserInterfaceHook plugin (classes `dciSkin_tabs` and `dciCourse`).
Without DciSkin the card still renders, but the object list is empty and the mandatory flag is ignored.

## ILIAS 11 compatibility
- `plugin.php`: ILIAS 11.0.0 - 11.999 (version 0.1.0 for the port, see the changelog).
- Plugins live under `public/Customizing/...` (web root is `public/`). `getCssFiles()` now returns
  `css/card.css`; ILIAS prepends the web-relative plugin directory (`getRelativeDirectory()`).
- The tile image fallback reads the object properties through `ilObject::getObjectProperties()`
  (`ILIAS\Object\ilObjectDIC` no longer exists).
- The typical learning time is read through the LOM service (`$DIC->learningObjectMetadata()`),
  `ilMDEducational` no longer exists.
- Dynamic properties of the GUI class are declared (PHP 8.2+).
- Import: the thumbnail file mapping uses the component name `components/ILIAS/File`.
- After installing/updating the plugin, run `composer dump-autoload` / the ILIAS setup `build`
  step so the plugin classes (and the DciSkin `inc/` classes) are in the class map.

## Changelog

### 0.1.2 (code review, batch 5: copy and life cycle)
- CON-03 (copy): when page content is copied (copy of a page, of a course or object with the copy
  wizard, copy and paste in the page editor), `onClone()` gives the copy its own thumbnail file
  (`ilObjFile::cloneObject()` outside the tree, new resource) instead of sharing the original one.
  A paste after a cut keeps the file (no other page uses it any more).
- CON-03 (course copy): `afterRepositoryCopy()` makes a card target the copy of its object when this object
  was copied in the same operation (copy wizard mapping); otherwise the card keeps its target.
- CON-03 (deletion), SEC-CRD-04: `onDelete()` deletes the thumbnail file of a deleted card (or of a deleted
  page or object) when no other card uses it; the stored pages (`page_object`, all languages) are checked
  first, so thumbnails already shared by copies made before 0.1.2 are kept while still used. A cut keeps it.
  Only files outside the repository tree are ever deleted.
- SEC-CRD-04: replacing the image in the card form creates a new file (the old one is no longer changed in
  place, which also changed the image of the copies sharing it) and deletes the old file when no other card
  uses it. The "delete" checkbox of the image field now removes the image (it was ignored).
- SEC-CRD-05 (partly): an uploaded thumbnail must really be a GIF, JPEG or PNG image (`getimagesize`), not only
  have the extension. No size limit of its own (PHP and ILIAS limits apply).
- SEC-CRD-06: on import, a target that cannot be mapped is cleared instead of keeping the ref_id of an object
  of another course: the card shows "Invalid object" in the page editor and nothing to the readers (an invalid
  or deleted target is now hidden outside the editor). The export no longer adds the targets outside the
  object holding the page (the import created a copy of them at the repository root).
- CON-18: the thumbnail (a file object outside the tree) is exported with the card and mapped on import
  (it was lost). A thumbnail whose file is missing no longer breaks the card: the tile image is used.

### 0.1.1 (code review, batches 1 to 4)
- SEC-CRD-01, SEC-ALL-03: every property and object value written in the card HTML is escaped with
  `htmlspecialchars(..., ENT_QUOTES)` (title, description, layout, type, links, image, learning time,
  score class); `addslashes()` is gone. The page XSL already turns `&`, `<`, `>` into entities, so
  existing entities are not encoded twice.
- SEC-CRD-02: the card is rendered only if the reader has `visible` on the target object (checked with
  `ilAccess`, which includes availability and preconditions). Without `read` the card is shown locked,
  without link. In the page editor, a card the editor may not see shows an explicit message.
  A group open to registration keeps its link (it leads to the join screen), as before.
- SEC-CRD-03, CON-17: the "mandatory" checkbox changes the course learning progress only if the editor
  has `edit_learning_progress` on the course (otherwise it is disabled). It now goes through the ILIAS LP
  API (`ilLPObjSettings`, `ilLPCollectionOfRepositoryObjects`, `ilLPStatusWrapper`) instead of SQL.
  The course is still switched to "collection of objects" when needed, but the editor is told so; an
  objective-based course is never changed, and objects ILIAS cannot count in the collection are refused.
- SEC-ALL-01: `create`, `create_plug`, `save` and `update` run only in a POST checked by ilCtrl's CSRF
  token (`cmd=post` + `rtoken`); `downloadFile` stays a GET.
- SEC-CRD-04 (partly): the thumbnail is served straight from the resource storage; displaying a card no
  longer increments the download counter of the image file (one database write per view).
- PERF-11: the learning progress of the reader is read once per object and per request, with one status
  lookup instead of three.
- CON-18: the export no longer fails when a card targets a deleted or trashed object; the exporter
  returns an empty string instead of `true`.
- CON-02: every call to the DciSkin classes (`dciSkin_tabs`, `dciCourse`) is guarded by `class_exists`.
- REL-06 (review follow-up): setting a card mandatory also converts an existing LP collection entry of
  another LP mode (seen as assigned by ILIAS, which wrote nothing) to the collection mode, as before;
  the `edit_learning_progress` check is unchanged.
