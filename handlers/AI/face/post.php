<?php

/**
 * What the logged in user may do with the face template of their own profile picture.
 * @param {array} $_REQUEST action: "forget" deletes the template
 * @return {void} Slot "face" says whether there is a template now
 */
function AI_face_post($params)
{
	$user = Users::loggedInUser(true);
	$action = Q::ifset($_REQUEST, 'action', null);
	if ($action !== 'forget') {
		throw new Q_Exception_WrongValue(array('field' => 'action', 'range' => 'forget'));
	}
	AI_Face::forget($user->id);
	Q_Response::setSlot('face', array('enrolled' => (bool)AI_Face::template($user->id)));
}
