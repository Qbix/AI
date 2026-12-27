<?php

/**
 * Webhook handler: Node has written cutout.png (see AI_Cutout::send), or could not.
 * The echo was signed by Q_Utils::sendToNode when the job was sent, so what it carries can be trusted if the signature checks.
 *
 * Route: AI/webhook/image/cutout
 *
 * @module AI
 */
function AI_webhook_image_cutout($params)
{
	Q_Request::handleInput();
	$echoSig = Q_Request::special('echo');
	$result = Q::ifset($_REQUEST, 'result', null);
	foreach (array('result', 'echoSig') as $name) {
		if (is_string($$name)) {
			$decoded = json_decode($$name, true);
			if (is_array($decoded)) {
				$$name = $decoded;
			}
		}
	}
	if (!is_array($echoSig) or !isset($echoSig['echo'])) {
		return '';
	}
	$sigField = Q_Config::get('Q', 'internal', 'sigField', 'sig');
	$provided = Q::ifset($echoSig, "Q.$sigField", Q::ifset($echoSig, 'Q', $sigField, null));
	if (!$provided or !Q_Utils::hashEquals(Q_Utils::signature(array('echo' => $echoSig['echo'])), $provided)) {
		Q::log('AI/webhook/image/cutout: echo signature invalid');
		return '';
	}
	$userId = Q::ifset($echoSig, 'echo', 'userId', null);
	$user = $userId ? Users_User::fetch($userId) : null;
	if (!$user) {
		return '';
	}
	if ($error = Q::ifset($result, 'error', null)) {
		AI_Cutout::log("failed for $userId: " . (is_string($error) ? $error : Q::json_encode($error)));
		return 'failed';
	}
	// they may have changed their picture while the model was working
	if ($user->icon !== Q::ifset($echoSig, 'echo', 'icon', null)
	or !($dir = AI_Cutout::iconDir($user))) {
		return 'changed';
	}
	AI_Cutout::useAsIcon($user, $dir);
	AI_Cutout::log("made for $userId");
	return 'made';
}
