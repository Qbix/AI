<?php

/**
 * @module AI
 */

/**
 * The face template of a person: 128 numbers that describe the face in their profile picture, taken when the picture is
 * uploaded, before anything is done to it. Other plugins compare it, on the person's own device, with what the camera
 * sees (see Calendars.Presence, which uses it to tell whether the person at an online event is the one who signed up).
 * The numbers are not a picture and a picture cannot be made from them, but they identify a person, so:
 *
 *  - nothing is made unless the config AI/face/enroll is true (it is not, by default);
 *  - they are kept in a stream, AI/face/template, published by the person with no access for anybody else, so that the person
 *    can read it and the server can, and no other user;
 *  - forget() empties it, and a person whose picture has no face, or several, has none.
 *
 * Node computes them (AI_Image.faceTemplate with face-api.js) and sends them back to AI/webhook/face/template, because
 * PHP does not wait for Node.
 *
 * @class AI_Face
 */
class AI_Face
{
	const STREAM = 'AI/face/template';
	const VERSION = 1;
	const SIZE = 128;

	/**
	 * Whether faces are enrolled at all
	 * @method enabled
	 * @static
	 * @return {boolean}
	 */
	static function enabled()
	{
		return (bool)Q_Config::get('AI', 'face', 'enroll', false);
	}

	/**
	 * The distance under which two templates are the same person
	 * @method threshold
	 * @static
	 * @return {double}
	 */
	static function threshold()
	{
		return (double)Q_Config::get('AI', 'face', 'threshold', 0.6);
	}

	/**
	 * Ask Node for the template of the person's picture. The answer comes to AI/webhook/face/template, which saves it.
	 * @method enroll
	 * @static
	 * @param {string} $userId
	 * @param {string} $imagePath The picture, as it was uploaded
	 * @return {boolean} Whether the request was sent
	 */
	static function enroll($userId, $imagePath)
	{
		if (!self::enabled() or !is_file($imagePath)) {
			return false;
		}
		return (bool)Q_Utils::sendToNode(
			array('Q/method' => 'AI/Face/template', 'imagePath' => $imagePath),
			null,
			array(
				'job' => true,
				'webhook' => 'AI/webhook/face/template',
				'echo' => array('userId' => $userId)
			)
		);
	}

	/**
	 * Whether a list of numbers is a template
	 * @method valid
	 * @static
	 * @param {mixed} $descriptor
	 * @return {boolean}
	 */
	static function valid($descriptor)
	{
		if (!is_array($descriptor) or count($descriptor) !== self::SIZE) {
			return false;
		}
		foreach ($descriptor as $x) {
			if (!(is_int($x) or is_float($x)) or !is_finite($x) or abs($x) > 2) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The stream of a person's template, published by the person
	 * @method stream
	 * @static
	 * @param {string} $userId
	 * @param {boolean} [$create=false]
	 * @return {Streams_Stream|null}
	 */
	static function stream($userId, $create = false)
	{
		$stream = Streams_Stream::fetch(null, $userId, self::STREAM);
		if ($stream or !$create) {
			return $stream;
		}
		return Streams_Stream::fetchOrCreate($userId, $userId, self::STREAM, array(
			'type' => self::STREAM,
			'skipAccess' => true,
			'fields' => array('title' => 'Face template')
		));
	}

	/**
	 * Keep a person's template
	 * @method save
	 * @static
	 * @param {string} $userId
	 * @param {array} $descriptor 128 numbers
	 * @return {boolean} False if they are not a template
	 */
	static function save($userId, $descriptor)
	{
		if (!self::valid($descriptor)) {
			return false;
		}
		$stream = self::stream($userId, true);
		$stream->content = Q::json_encode(array(
			'v' => self::VERSION,
			'd' => array_map(function ($x) {
				return round($x, 4);
			}, array_values($descriptor)),
			'at' => time()
		));
		$stream->save();
		return true;
	}

	/**
	 * A person's template
	 * @method template
	 * @static
	 * @param {string} $userId
	 * @return {array|null} 128 numbers
	 */
	static function template($userId)
	{
		$stream = self::stream($userId);
		$data = $stream ? json_decode((string)$stream->content, true) : null;
		return (is_array($data) and self::valid(Q::ifset($data, 'd', null))) ? $data['d'] : null;
	}

	/**
	 * Delete a person's template
	 * @method forget
	 * @static
	 * @param {string} $userId
	 */
	static function forget($userId)
	{
		if ($stream = self::stream($userId)) {
			$stream->content = '';
			$stream->save();
		}
	}

	/**
	 * The Euclidean distance between two templates
	 * @method distance
	 * @static
	 * @param {array} $a
	 * @param {array} $b
	 * @return {double} INF if they cannot be compared
	 */
	static function distance($a, $b)
	{
		if (!self::valid($a) or !self::valid($b)) {
			return INF;
		}
		$sum = 0;
		foreach ($a as $i => $x) {
			$sum += ($x - $b[$i]) * ($x - $b[$i]);
		}
		return sqrt($sum);
	}

	/**
	 * The path of the largest icon of a person among the sizes that were saved, which is the picture as it was uploaded as
	 * near as the sizes keep it
	 * @method largestIcon
	 * @static
	 * @param {string} $iconDir The directory the sizes of the icon are in
	 * @return {string|null}
	 */
	static function largestIcon($iconDir)
	{
		$best = null;
		$bestSize = 0;
		foreach (glob($iconDir . DS . '*.png') as $file) {
			$name = pathinfo($file, PATHINFO_FILENAME);
			if (is_numeric($name) and (int)$name > $bestSize) {
				$bestSize = (int)$name;
				$best = $file;
			}
		}
		return $best;
	}
}
