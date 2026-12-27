<?php
/**
 * When a user's icon changes, optionally produce a background-removed cutout
 * via AI_Image::promptFace() and save it as cutout.png alongside the icon sizes.
 *
 * Enable with:  "AI": { "image": { "autoFaceIcon": true } }
 *
 * Before that, and independently of it, a person's face is enrolled when "AI": { "face": { "enroll": true } }: the numbers
 * that describe the face in the picture as uploaded are asked of Node (see AI_Face) and kept in a stream only the person
 * can read, for other plugins to compare with a camera on the person's own device.
 *
 * The cutout is saved once per icon timestamp directory. If cutout.png already
 * exists the work is skipped, so re-fires and retries are safe.
 *
 * @module AI
 */
function AI_after_Users_icon_changed($params)
{
	$enroll = AI_Face::enabled();
	if (!$enroll and !Q_Config::get('AI', 'image', 'autoFaceIcon', false)) {
		return;
	}

	extract($params);
	/**
	 * @var Users_User $user
	 * @var string $path
	 * @var string $subpath
	 */

	// $path is relative to the web directory
	$iconDir = realpath(APP_WEB_DIR . DS . $path . DS . $subpath);
	if (!$iconDir or !is_dir($iconDir)) {
		return;
	}

	// The face is enrolled from the picture as it was uploaded.
	// Node answers later, at AI/webhook/face/template.
	if ($enroll and $icon = AI_Face::largestIcon($iconDir)) {
		AI_Face::enroll($user->id, $icon);
	}

	// The cutout takes a while, so it is made in another process. Community logos are left alone.
	if (Q_Config::get('AI', 'image', 'autoFaceIcon', false) and !Users::isCommunityId($user->id)) {
		AI_Cutout::queue($user->id);
	}
}
