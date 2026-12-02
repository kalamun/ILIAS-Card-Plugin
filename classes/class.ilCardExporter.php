<?php

/**
 * Class ilCardExporter
 * @author Oskar Truffer <ot@studer-raimann.ch>
 */
class ilCardExporter extends ilXmlExporter
{
    /**
     * Only the thumbnail of a card is exported as a dependency.
     *
     * CRD-EXP-01 (27/10/2026): the target of a card (ref_id) is no longer exported as a dependency. Since
     * SEC-CRD-06, only a target inside the object holding the page was kept, and such a target is exported
     * anyway by the export of that object (container export), in its own export set. As a dependency it was
     * exported a second time inside the set of the container, which broke the import of SCORM modules
     * targeted by a card (ILIAS imports the module at this first occurrence, where its properties.xml and
     * content.zip are missing: "file_get_contents(.../properties.xml)"), and doubled the size of the export.
     * The import still maps the target through the references mapped by the container import
     * (ilCardImporter), and clears it if the target was not exported.
     */
    public function getXmlExportHeadDependencies(string $a_entity, string $a_target_release, array $a_ids) : array
    {
        $deps = [];
        foreach ($a_ids as $id) {
            $properties = ilPageComponentPluginExporter::getPCProperties($id);
            if (empty($properties["thumbnail"])) {
                continue;
            }
            // CON-18: the thumbnail is a file object outside the repository tree (no ref_id):
            // it is exported with the card so the import can map it
            $obj_id = (int) $properties["thumbnail"];
            if (ilObject::_lookupType($obj_id) !== "file") {
                continue;
            }
            $component = ilObjectDefinition::getComponentForType("file");
            if (!empty($component)) {
                $deps[] = array(
                    "component" => $component,
                    "entity" => "file",
                    "ids" => $obj_id
                );
            }
        }

        return $deps;
    }

    /**
     * Get xml representation
     * @param string        entity
     * @param string        schema version
     * @param string        id
     * @return    string        xml string
     */
    public function getXmlRepresentation(string $a_entity, string $a_schema_version, string $a_id) : string
    {
        return "";
    }

    public function init() : void
    {
        // TODO: Implement init() method.
    }

    /**
     * Get tail dependencies
     * @param string        entity
     * @param string        target release
     * @param array        ids
     * @return        array        array of array with keys "component", entity", "ids"
     */
    public function getXmlExportTailDependencies(string $a_entity, string $a_target_release, array $a_ids) : array
    {
        return array();
    }

    /**
     * Returns schema versions that the component can export to.
     * ILIAS chooses the first one, that has min/max constraints which
     * fit to the target release. Please put the newest on top. Example:
     *        return array (
     *        "4.1.0" => array(
     *            "namespace" => "http://www.ilias.de/Services/MetaData/md/4_1",
     *            "xsd_file" => "ilias_md_4_1.xsd",
     *            "min" => "4.1.0",
     *            "max" => "")
     *        );
     * @param string $a_entity
     * @return string[][]
     */
    public function getValidSchemaVersions(string $a_entity) : array
    {
        return array(
            "5.2.0" => array(
                "namespace" => "http://www.ilias.de/Plugins/Card/md/5_2",
                "xsd_file" => "ilias_md_5_2.xsd",
                "min" => "5.2.0",
                "max" => ""
            )
        );
    }
}