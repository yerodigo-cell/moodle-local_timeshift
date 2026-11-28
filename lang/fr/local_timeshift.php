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

$string['action_changeavailability'] = 'Changer la disponibilité';
$string['action_deleteactivities'] = 'Supprimer';
$string['action_findreplace'] = 'Rechercher & Remplacer dans les noms';
$string['action_setallowfromdate'] = 'Définir la date d\'ouverture';
$string['action_setcutoffdate'] = 'Définir la date limite';
$string['action_setduedate'] = 'Définir la date d\'échéance';
$string['action_setrestrictions'] = 'Définir les restrictions';
$string['action_shift_dates_all'] = 'Cette action décalera les dates de toutes les activités.';
$string['action_shift_dates_selected'] = 'Cette action décalera les dates de {$a} activités.';
$string['action_shiftdates'] = 'Décaler les dates';
$string['actionsforselected'] = 'Actions pour la sélection';
$string['activitiesselected'] = '{$a} activities selected';
$string['activitiesselected_plural'] = ' activités sélectionnées';
$string['activitiesselected_singular'] = ' activité sélectionnée';
$string['activity'] = 'Activité';
$string['activityname'] = 'Nom de l\'activité';
$string['addtodates'] = 'Ajouter aux dates';
$string['ajaxerror'] = 'AJAX HTTP Error';
$string['allowfromdate'] = 'Date d\'ouverture';
$string['allstatuses'] = 'Tous les statuts';
$string['alltypes'] = 'Tous les types';
$string['apply'] = 'Appliquer';
$string['applyreplace'] = 'Appliquer le remplacement';
$string['back'] = 'Retour';
$string['bulkshiftall'] = 'Décalage en masse des dates (Toutes)';
$string['cancel'] = 'Annuler';
$string['clearselection'] = 'Effacer la sélection';
$string['confirmdiscard'] = 'Confirmer l\'abandon';
$string['currentdate'] = 'Date actuelle :';
$string['cutoffdate'] = 'Date limite';
$string['days'] = 'Jours';
$string['direction'] = 'Direction';
$string['discard'] = 'Ignorer';
$string['discardchangeswarning'] = 'Êtes-vous sûr de vouloir abandonner toutes les modifications non enregistrées ?';
$string['duedate'] = 'Date d\'échéance';
$string['error'] = 'Error';
$string['errorupdate'] = 'Erreur lors de la mise à jour des enregistrements de la base de données.';
$string['example'] = 'Exemple :';
$string['find'] = 'Rechercher';
$string['hidden'] = 'Caché';
$string['lite_installed'] = 'Installed successfully. Save time managing your course activities!';
$string['modal_delete_cannot_undo'] = 'Cette action est irréversible.';
$string['modal_delete_confirm'] = 'Oui, marquer pour suppression';
$string['modal_delete_title'] = 'Supprimer des activités';
$string['modal_delete_warning'] = 'Êtes-vous sûr de vouloir supprimer les activités sélectionnées ? Cela les retirera définitivement du cours et supprimera toutes les notes et soumissions des étudiants associées.';
$string['modal_shift_selected_warning'] = 'Cette action décalera les dates pour les <strong>{$a} activités sélectionnées</strong>.';
$string['modal_shift_warning'] = 'Cette action décalera les dates pour <strong>toutes les {$a} activités</strong>.';
$string['modulename'] = 'Module';
$string['months'] = 'Mois';
$string['newallowfromdate'] = 'Nouvelle date d\'ouverture';
$string['newavailability'] = 'Nouvelle disponibilité';
$string['newcutoffdate'] = 'Nouvelle date limite';
$string['newdate'] = 'Nouvelle date :';
$string['newduedate'] = 'Nouvelle date d\'échéance';
$string['opendate'] = 'Date d\'ouverture';
$string['pagedescription'] = 'Timeshift';
$string['pagedescription_help'] = 'Gérez les dates d\'ouverture, de fermeture et les restrictions pour toutes les activités du cours.<br><br>Utilisez les filtres pour trouver des éléments spécifiques ou appliquer des modifications en masse.<br><br>Vous pouvez utiliser le glisser-déposer pour réorganiser les éléments. Les sections vides ne seront pas affichées.';
$string['pagetitle'] = 'Timeshift';
$string['pending_deletion'] = 'En attente de suppression';
$string['pluginname'] = 'Timeshift';
$string['pluginname_help'] = 'Manage course dates';
$string['previewchanges'] = 'Aperçu des modifications';
$string['privacy:metadata'] = 'Le plugin Timeshift ne stocke aucune donnée personnelle.';
$string['replacementtext'] = 'Texte de remplacement...';
$string['replacewith'] = 'Remplacer par';
$string['restrictions'] = 'Restrictions';
$string['savechanges'] = 'Enregistrer les modifications';
$string['saving'] = 'Enregistrement...';
$string['searchbyname'] = 'Rechercher par nom';
$string['section'] = 'Section';
$string['selectwhattoshift'] = 'Sélectionner quoi décaler';
$string['shiftby'] = 'Décaler de';
$string['shiftdays'] = 'Ajouter/Soustraire des jours';
$string['shiftmodaltitle'] = 'Décalage en masse des dates';
$string['shiftmodaltitle_help'] = 'Utilisez cet outil pour avancer ou reculer les dates de toutes les activités d\'un nombre spécifique de jours. C\'est extrêmement utile lors de la réutilisation d\'un cours d\'un semestre ou d\'une année précédente.<br><br><b>Remarque :</b> Si une activité n\'a pas de date configurée, cette action ne s\'y appliquera pas.';
$string['status'] = 'Statut';
$string['stealth'] = 'Furtif';
$string['subtractfromdates'] = 'Soustraire des dates';
$string['success'] = 'Succès';
$string['successsaved'] = 'Modifications enregistrées avec succès.';
$string['texttofind'] = 'Texte à rechercher...';
$string['timeshift:manage'] = 'Manage Timeshift';
$string['totalactivities'] = 'Total des activités :';
$string['type'] = 'Type';
$string['visible'] = 'Visible';
$string['weeks'] = 'Semaines';
