<?php

namespace GlpiPlugin\Guacamode;

use CommonGLPI;
use Html;
use ProfileRight;
use Session;

class Profile extends \Profile
{
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof \Profile && $item->getField('id')) {
            return self::createTabEntry(__('Remote Access', 'guacamode'));
        }
        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof \Profile) {
            $profile = new self();
            // Copy the already-loaded fields (including rights merged by post_getFromDB)
            // so displayRightsChoiceMatrix can read current checkbox states.
            $profile->fields = $item->fields;
            $profile->showFormGuacamode((int) $item->getID());
        }
        return true;
    }

    public function showFormGuacamode(int $profiles_id): void
    {
        // Use session check — $this->can() would query a non-existent table
        if (!Session::haveRight(\Profile::$rightname, READ)) {
            return;
        }

        // Ensure our right is loaded in fields (in case it wasn't in $item->fields)
        if (!isset($this->fields[Connection::$rightname])) {
            $loaded = ProfileRight::getProfileRights($profiles_id, [Connection::$rightname]);
            $this->fields[Connection::$rightname] = $loaded[Connection::$rightname] ?? 0;
        }

        $can_edit = Session::haveRight(\Profile::$rightname, UPDATE);

        echo "<div class='spaced'>";

        if ($can_edit) {
            echo "<form method='post' action='" . htmlspecialchars(\Profile::getFormURL()) . "'>";
            echo Html::hidden('id', ['value' => $profiles_id]);
        }

        $this->displayRightsChoiceMatrix(
            [
                [
                    'itemtype' => Connection::class,
                    'label'    => Connection::getTypeName(Session::getPluralNumber()),
                    'field'    => Connection::$rightname,
                ],
            ],
            [
                'canedit' => $can_edit,
                'title'   => __('Remote Access', 'guacamode'),
            ]
        );

        if ($can_edit) {
            echo "<div class='text-center'>";
            echo Html::submit(_sx('button', 'Save'), ['name' => 'update']);
            echo "</div>\n";
            Html::closeForm();
        }

        echo "</div>";
    }
}
