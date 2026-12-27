<?php

/**
 * Webhook handler: receives the face template of a picture from Node (see AI_Face::enroll). Node posts
 * { Q.jobId, Q.echo, result } when AI/Face/template is done. The echo was signed by Q_Utils::sendToNode when the job was
 * sent, so what it carries (the person it was for) can be trusted if the signature checks.
 *
 * Route: AI/webhook/face/template
 *
 * @module AI
 */
function AI_webhook_face_template($params)
{
	Q_Request::handleInput();
	$jobId = Q_Request::special('jobId');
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
	if (!$jobId or !is_array($result) or !is_array($echoSig) or !isset($echoSig['echo'])) {
		return '';
	}
	$sigField = Q_Config::get('Q', 'internal', 'sigField', 'sig');
	// Q_Utils::sign puts the signature under the key "Q.sig" (a single key with a dot in it)
	$provided = Q::ifset($echoSig, "Q.$sigField", Q::ifset($echoSig, 'Q', $sigField, null));
	if (!$provided or !Q_Utils::hashEquals(Q_Utils::signature(array('echo' => $echoSig['echo'])), $provided)) {
		Q::log("AI/webhook/face/template: echo signature invalid for jobId=$jobId");
		return '';
	}
	$userId = Q::ifset($echoSig, 'echo', 'userId', null);
	if (!$userId) {
		return '';
	}
	if ($error = Q::ifset($result, 'error', null)) {
		// Node couldn't look at the picture, which says nothing about the face: keep what is there
		Q::log("AI/webhook/face/template: $userId: $error", 'warnings');
		return 'failed';
	}
	$descriptor = Q::ifset($result, 'descriptor', null);
	if ($descriptor === null) {
		// a picture with no face, or with several, says nothing about who the person is: the template that was there goes
		AI_Face::forget($userId);
		return 'none';
	}
	return AI_Face::save($userId, $descriptor) ? 'saved' : 'invalid';
}
