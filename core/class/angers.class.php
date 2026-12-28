<?php

/* This file is part of Jeedom.
*
* Jeedom is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version.
*
* Jeedom is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
* GNU General Public License for more details.
*
* You should have received a copy of the GNU General Public License
* along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
*/

/* * ***************************Includes********************************* */
require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

class angers extends eqLogic {
	public static $_widgetPossibility = array('custom' => true);

	public static function cronDaily() {
    $eqLogics = eqLogic::byType('angers', true);
    foreach ($eqLogics as $eqLogic) {
      $eqLogic->refreshAll();
    }
  }

	public function loadCmdFromConf($type) {
		if (!is_file(dirname(__FILE__) . '/../config/devices/' . $type . '.json')) {
			return;
		}
		$content = file_get_contents(dirname(__FILE__) . '/../config/devices/' . $type . '.json');
		if (!is_json($content)) {
			return;
		}
		$device = json_decode($content, true);
		if (!is_array($device) || !isset($device['commands'])) {
			return true;
		}
		foreach ($device['commands'] as $command) {
			$cmd = null;
			foreach ($this->getCmd() as $liste_cmd) {
				if ((isset($command['logicalId']) && $liste_cmd->getLogicalId() == $command['logicalId'])
				|| (isset($command['name']) && $liste_cmd->getName() == $command['name'])) {
					$cmd = $liste_cmd;
					break;
				}
			}
			if ($cmd == null || !is_object($cmd)) {
				$cmd = new angersCmd();
				$cmd->setEqLogic_id($this->getId());
				utils::a2o($cmd, $command);
				$cmd->save();
			}
		}
	}

	public function postSave() {
		$this->loadCmdFromConf('angers');
		$this->refreshAll();
	}

	public function refreshAll() {
		$this->poubelleOM();
		$this->poubelleTri();
		$this->resultCrue();
		$this->resultPollen();
		$this->resultPolluant();
		$this->refreshWidget();
	}

	public function findDates($_result) {
		$time = strtotime('UTC today');
		$tomorrow = strtotime('UTC + 1 day');
		$return['previous'] = 0;
		$return['next'] = date('Y-m-d',strtotime('UTC +1 year'));
		$return['binary'] = 0;
		$return['tomorrow'] = 0;
		$return['exception'] = 0;
		log::add('angers', 'debug', 'Date - Today ' . $time);
		log::add('angers', 'debug', 'Date - Tomorrow ' . $tomorrow);
		foreach ($_result['records'] as $elt) {
			$actual = strtotime('UTC ' . $elt['fields']['date_collecte']);
			log::add('angers', 'debug', 'Date - ' . date('Y-m-d',$time) . ' ' . date('Y-m-d',$tomorrow) . ' ' . $elt['fields']['date_collecte']);
			if (($actual < $time) && ($actual > strtotime($return['previous']))) {
				$return['previous'] = $elt['fields']['date_collecte'];
			}
			if (($actual > $time) && ($actual < strtotime($return['next']))) {
				$return['next'] = $elt['fields']['date_collecte'];
				$return['exception'] = ($elt['fields']['exception'] == 'N') ? 0:1;
			}
			if ($elt['fields']['date_collecte'] == date('Y-m-d',$time)) {
				$return['binary'] = 1;
			}
			if ($elt['fields']['date_collecte'] == date('Y-m-d',$tomorrow)) {
				$return['tomorrow'] = 1;
			}
		}
		return $return;
	}

	public function pollen($_result) {
		$return = array();
		foreach ($_result['records'] as $elt) {
			$return[$elt['fields']['name']] = $elt['fields']['state'];
			$return['text' . $elt['fields']['name']] = $elt['fields']['value'];
		}
		return $return;
	}

	public function polluant($_result) {
		$return = array();
		foreach ($_result['records'] as $elt) {
			$return[$elt['fields']['sous_indice_2_polluant_name']] = $elt['fields']['sous_indice_2_valeur'];
			$return['text' . $elt['fields']['sous_indice_2_polluant_name']] = $elt['fields']['sous_indice_2_indice'];
			$return['couleur' . $elt['fields']['sous_indice_2_polluant_name']] = $elt['fields']['sous_indice_2_couleur'];
		}
		return $return;
	}

	public function vigicrue($_result) {
		return isset($_result['records'][0]['fields']['hauteur']) ? array('niveau' => $_result['records'][0]['fields']['hauteur']) : array();
	}

	public function callOpenData($_url) {
		if ($_url == '') {
			return array('records' => array());
		}
		$request_http = new com_http($_url);
		$request_http->setNoReportError(true);
		$return = json_decode((string) $request_http->exec(15,2), true);
		if (!isset($return['records']) || !is_array($return['records'])) {
			log::add('angers', 'error', __('Réponse invalide de data.angers.fr : ', __FILE__) . $_url);
			return array('records' => array());
		}
		return $return;
	}

	/**
	 * Met à jour une commande seulement si la donnée est présente dans la réponse
	 */
	public function updateIfSet($_logicalId, $_data, $_key) {
		if (isset($_data[$_key])) {
			$this->checkAndUpdateCmd($_logicalId, $_data[$_key]);
		}
	}

	public function poubelleOM() {
		$data = $this->callOpenData($this->getConfiguration('urlOM'));
		if (count($data['records']) == 0) {
			return;
		}
		$data = $this->findDates($data);
		$this->checkAndUpdateCmd('om:previous', $data['previous']);
		$this->checkAndUpdateCmd('om:next', $data['next']);
		$this->checkAndUpdateCmd('om:binary', $data['binary']);
		$this->checkAndUpdateCmd('om:tomorrow', $data['tomorrow']);
		$this->checkAndUpdateCmd('om:exception', $data['exception']);
	}

	public function poubelleTri() {
		$data = $this->callOpenData($this->getConfiguration('urlTri'));
		if (count($data['records']) == 0) {
			return;
		}
		$data = $this->findDates($data);
		$this->checkAndUpdateCmd('tri:previous', $data['previous']);
		$this->checkAndUpdateCmd('tri:next', $data['next']);
		$this->checkAndUpdateCmd('tri:binary', $data['binary']);
		$this->checkAndUpdateCmd('tri:tomorrow', $data['tomorrow']);
		$this->checkAndUpdateCmd('tri:exception', $data['exception']);
	}

	public function resultCrue() {
		$data = $this->vigicrue($this->callOpenData('https://data.angers.fr/api/records/1.0/search/?dataset=vigicrues-hauteurs-et-debits-des-cours-deau&q=&rows=1&facet=station_id&facet=lbstationhydro&facet=cdcommune&facet=timestamp&facet=cdzonehydro&facet=nom_com&facet=nom_reg&facet=nom_epci&facet=nom_dep'));
		$this->updateIfSet('crue:niveau', $data, 'niveau');
	}

	public function resultPolluant() {
		$data = $this->polluant($this->callOpenData($this->getConfiguration('polluant')));
		$this->updateIfSet('polluant:PM25', $data, 'PM25');
		$this->updateIfSet('polluant:PM10', $data, 'PM10');
		$this->updateIfSet('polluant:SO2', $data, 'SO2');
		$this->updateIfSet('polluant:O3', $data, 'O3');
		$this->updateIfSet('polluant:textPM25', $data, 'textPM25');
		$this->updateIfSet('polluant:textPM10', $data, 'textPM10');
		$this->updateIfSet('polluant:textSO2', $data, 'textSO2');
		$this->updateIfSet('polluant:textO3', $data, 'textO3');
		$this->updateIfSet('polluant:couleurPM25', $data, 'couleurPM25');
		$this->updateIfSet('polluant:couleurPM10', $data, 'couleurPM10');
		$this->updateIfSet('polluant:couleurSO2', $data, 'couleurSO2');
		$this->updateIfSet('polluant:couleurO3', $data, 'couleurO3');
	}

	public function resultPollen() {
		$data = $this->pollen($this->callOpenData('https://data.angers.fr/api/records/1.0/search/?dataset=pollinarium-sentinelle-angers&q=&rows=20&facet=group'));
		$this->updateIfSet('pollen:Armoise', $data, 'Armoise');
		$this->updateIfSet('pollen:Saule', $data, 'Saule');
		$this->updateIfSet('pollen:Fromental', $data, 'Fromental');
		$this->updateIfSet('pollen:Noisetier', $data, 'Noisetier');
		$this->updateIfSet('pollen:Frêne', $data, 'Frêne');
		$this->updateIfSet('pollen:Flouve', $data, 'Flouve');
		$this->updateIfSet('pollen:Bouleau', $data, 'Bouleau');
		$this->updateIfSet('pollen:Chêne rouvre', $data, 'Chêne rouvre');
		$this->updateIfSet('pollen:Plantain', $data, 'Plantain');
		$this->updateIfSet('pollen:Dactyle', $data, 'Dactyle');
		$this->updateIfSet('pollen:Bouleau', $data, 'Bouleau');
		$this->updateIfSet('pollen:Aulne', $data, 'Aulne');
		$this->updateIfSet('pollen:Cyprès', $data, 'Cyprès');
		$this->updateIfSet('pollen:Peuplier', $data, 'Peuplier');
		$this->updateIfSet('pollen:Ray-grass', $data, 'Ray-grass');
		$this->updateIfSet('pollen:Vulpin', $data, 'Vulpin');
		$this->updateIfSet('pollen:Houlque', $data, 'Houlque');
		$this->updateIfSet('pollen:Fléole', $data, 'Fléole');
		$this->updateIfSet('pollenText:Armoise', $data, 'textArmoise');
		$this->updateIfSet('pollenText:Saule', $data, 'textSaule');
		$this->updateIfSet('pollenText:Fromental', $data, 'textFromental');
		$this->updateIfSet('pollenText:Noisetier', $data, 'textNoisetier');
		$this->updateIfSet('pollenText:Frêne', $data, 'textFrêne');
		$this->updateIfSet('pollenText:Flouve', $data, 'textFlouve');
		$this->updateIfSet('pollenText:Bouleau', $data, 'textBouleau');
		$this->updateIfSet('pollenText:Chêne rouvre', $data, 'textChêne rouvre');
		$this->updateIfSet('pollenText:Plantain', $data, 'textPlantain');
		$this->updateIfSet('pollenText:Dactyle', $data, 'textDactyle');
		$this->updateIfSet('pollenText:Bouleau', $data, 'textBouleau');
		$this->updateIfSet('pollenText:Aulne', $data, 'textAulne');
		$this->updateIfSet('pollenText:Cyprès', $data, 'textCyprès');
		$this->updateIfSet('pollenText:Peuplier', $data, 'textPeuplier');
		$this->updateIfSet('pollenText:Ray-grass', $data, 'textRay-grass');
		$this->updateIfSet('pollenText:Vulpin', $data, 'textVulpin');
		$this->updateIfSet('pollenText:Houlque', $data, 'textHoulque');
		$this->updateIfSet('pollenText:Fléole', $data, 'textFléole');
	}

	public function toHtml($_version = 'dashboard') {
    $replace = $this->preToHtml($_version);
    if (!is_array($replace)) {
      return $replace;
    }
    $version = jeedom::versionAlias($_version);
    if ($this->getDisplay('hideOn' . $version) == 1) {
      return '';
    }
		foreach ($this->getCmd('info') as $cmd) {
      $replace['#' . $cmd->getLogicalId() . '#'] = $cmd->execCmd();
			if (strpos($cmd->getLogicalId(),'pollen:') !== false) {
				$color = 'black';
				switch ($cmd->execCmd()) {
		      case '-1': $color = 'black'; break;
		      case '0':  $color = 'black'; break;
		      case '1':  $color = 'lime';  break;
		      case '2':  $color = 'green'; break;
		      case '3':  $color = 'yellow'; break;
		      case '4':  $color = 'orange'; break;
		      case '5':  $color = 'red';    break;
		    }
				$replace['#' . $cmd->getLogicalId() . 'Color#'] = $color;
			}
    }
		$replace['#om:color#'] = (isset($replace['#om:binary#']) && $replace['#om:binary#'] == 1) ? 'green' : '';
		$replace['#tri:color#'] = (isset($replace['#tri:binary#']) && $replace['#tri:binary#'] == 1) ? 'green' : '';
		return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $version, 'angers', __CLASS__)));
	}

}

class angersCmd extends cmd {

}
?>
