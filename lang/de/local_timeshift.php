<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Timeshift (local_timeshift)
 *
 * @package     local_timeshift
 * @copyright   2026 EduPlugins Studio
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['action_changeavailability'] = 'Verfügbarkeit ändern';
$string['action_deleteactivities'] = 'Löschen';
$string['action_findreplace'] = 'Suchen & Ersetzen in Namen';
$string['action_setallowfromdate'] = 'Eröffnungsdatum festlegen';
$string['action_setcutoffdate'] = 'Abgabeschluss festlegen';
$string['action_setduedate'] = 'Fälligkeitsdatum festlegen';
$string['action_setrestrictions'] = 'Einschränkungen festlegen';
$string['action_shift_dates_all'] = 'Diese Aktion verschiebt die Daten für alle Aktivitäten.';
$string['action_shift_dates_selected'] = 'Diese Aktion verschiebt die Daten für {$a} Aktivitäten.';
$string['action_shiftdates'] = 'Daten verschieben';
$string['actionsforselected'] = 'Aktionen für die Auswahl';
$string['activitiesselected'] = '{$a} activities selected';
$string['activitiesselected_plural'] = ' Aktivitäten ausgewählt';
$string['activitiesselected_singular'] = ' Aktivität ausgewählt';
$string['activity'] = 'Aktivität';
$string['activityname'] = 'Aktivitätsname';
$string['addtodates'] = 'Zu Daten hinzufügen';
$string['ajaxerror'] = 'AJAX HTTP Error';
$string['allowfromdate'] = 'Eröffnungsdatum';
$string['allstatuses'] = 'Alle Status';
$string['alltypes'] = 'Alle Typen';
$string['apply'] = 'Anwenden';
$string['applyreplace'] = 'Ersetzen anwenden';
$string['back'] = 'Zurück';
$string['bulkshiftall'] = 'Massenverschiebung von Daten (Alle)';
$string['cancel'] = 'Abbrechen';
$string['clearselection'] = 'Auswahl aufheben';
$string['confirmdiscard'] = 'Verwerfen bestätigen';
$string['currentdate'] = 'Aktuelles Datum:';
$string['cutoffdate'] = 'Abgabeschluss';
$string['days'] = 'Tage';
$string['direction'] = 'Richtung';
$string['discard'] = 'Verwerfen';
$string['discardchangeswarning'] = 'Möchten Sie wirklich alle nicht gespeicherten Änderungen verwerfen?';
$string['duedate'] = 'Fälligkeitsdatum';
$string['error'] = 'Error';
$string['errorupdate'] = 'Fehler beim Aktualisieren der Datenbankeinträge.';
$string['example'] = 'Beispiel:';
$string['find'] = 'Suchen';
$string['hidden'] = 'Verborgen';
$string['lite_installed'] = 'Installed successfully. Save time managing your course activities!';
$string['modal_delete_cannot_undo'] = 'Diese Aktion kann nicht rückgängig gemacht werden.';
$string['modal_delete_confirm'] = 'Ja, zum Löschen markieren';
$string['modal_delete_title'] = 'Aktivitäten löschen';
$string['modal_delete_warning'] = 'Sind Sie sicher, dass Sie die ausgewählten Aktivitäten löschen möchten? Dadurch werden sie dauerhaft aus dem Kurs entfernt und alle zugehörigen Noten und Abgaben der Teilnehmer gelöscht.';
$string['modal_shift_selected_warning'] = 'Diese Aktion verschiebt die Daten für die <strong>{$a} ausgewählten Aktivitäten</strong>.';
$string['modal_shift_warning'] = 'Diese Aktion verschiebt die Daten für <strong>alle {$a} Aktivitäten</strong>.';
$string['modulename'] = 'Modul';
$string['months'] = 'Monate';
$string['newallowfromdate'] = 'Neues Eröffnungsdatum';
$string['newavailability'] = 'Neue Verfügbarkeit';
$string['newcutoffdate'] = 'Neuer Abgabeschluss';
$string['newdate'] = 'Neues Datum:';
$string['newduedate'] = 'Neues Fälligkeitsdatum';
$string['opendate'] = 'Eröffnungsdatum';
$string['pagedescription'] = 'Timeshift';
$string['pagedescription_help'] = 'Verwalten Sie Eröffnungsdaten, Schließungsdaten und Einschränkungen für alle Kursaktivitäten.<br><br>Verwenden Sie die Filter, um bestimmte Elemente zu finden oder Änderungen massenhaft anzuwenden.<br><br>Sie können Drag & Drop verwenden, um Elemente neu anzuordnen. Leere Abschnitte werden nicht angezeigt.';
$string['pagetitle'] = 'Timeshift';
$string['pending_deletion'] = 'Ausstehende Löschung';
$string['pluginname'] = 'Timeshift';
$string['pluginname_help'] = 'Manage course dates';
$string['previewchanges'] = 'Änderungen in der Vorschau anzeigen';
$string['privacy:metadata'] = 'Das Timeshift Plugin speichert keine persönlichen Daten.';
$string['replacementtext'] = 'Ersatztext...';
$string['replacewith'] = 'Ersetzen durch';
$string['restrictions'] = 'Einschränkungen';
$string['savechanges'] = 'Änderungen speichern';
$string['saving'] = 'Speichern...';
$string['searchbyname'] = 'Nach Namen suchen';
$string['section'] = 'Abschnitt';
$string['selectwhattoshift'] = 'Wählen Sie aus, was verschoben werden soll';
$string['shiftby'] = 'Verschieben um';
$string['shiftdays'] = 'Tage hinzufügen/subtrahieren';
$string['shiftmodaltitle'] = 'Massenverschiebung von Daten';
$string['shiftmodaltitle_help'] = 'Verwenden Sie dieses Tool, um alle Aktivitätsdaten um eine bestimmte Anzahl von Tagen vor- oder zurückzuverschieben. Dies ist äußerst nützlich, wenn ein Kurs aus einem vorherigen Semester oder Jahr wiederverwendet wird.<br><br><b>Hinweis:</b> Wenn für eine Aktivität kein Datum konfiguriert ist, wird diese Aktion nicht darauf angewendet.';
$string['status'] = 'Status';
$string['stealth'] = 'Unsichtbar';
$string['subtractfromdates'] = 'Von Daten subtrahieren';
$string['success'] = 'Erfolg';
$string['successsaved'] = 'Änderungen erfolgreich gespeichert.';
$string['texttofind'] = 'Zu suchender Text...';
$string['timeshift:manage'] = 'Manage Timeshift';
$string['totalactivities'] = 'Gesamte Aktivitäten:';
$string['type'] = 'Typ';
$string['visible'] = 'Sichtbar';
$string['weeks'] = 'Wochen';
