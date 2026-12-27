<?php

/**
 * @module AI
 */

/**
 * Makes cutout.png, a version of a person's picture with the background removed,
 * next to the sizes of their icon. Config under "AI": {"image": {...}}
 *
 *  - "autoFaceIcon": true    make one whenever someone changes their icon
 *  - "cutoutExisting": true  make them for existing icons when the plugin is upgraded to 0.2
 *  - "cutoutAsIcon": true    show the cutout as the person's icon, everywhere icons appear
 *
 * With "cutoutAsIcon" the person's icon is pointed at a folder next to the old one, named with "-nobg" added,
 * holding each size in Q/images/Users/icon/sizes made from the cutout, plus cutout.png. The old folder is left
 * as it was. A "-nobg" folder is never made twice, so someone pointed back to their old folder stays there.
 *
 * Each one is a paid call to an image model, and takes a while, so both are off by default.
 *
 * @class AI_Cutout
 */
class AI_Cutout
{
	const FILENAME = 'cutout.png';
	const SUFFIX = '-nobg';

	/**
	 * The directory of a person's icon, if they have a picture of their own
	 * @method iconDir
	 * @static
	 * @param {Users_User} $user
	 * @return {string|null} null for default icons, community logos and missing files
	 */
	static function iconDir($user)
	{
		if (!$user or Users::isCommunityId($user->id)
		or !preg_match('#/Q/uploads/.*/(icon|invited)/[^/]+$#', (string)$user->icon)) {
			return null;
		}
		$relative = substr($user->icon, strpos($user->icon, 'Q/uploads/'));
		$dir = realpath(APP_WEB_DIR . DS . str_replace('/', DS, $relative));
		return ($dir and is_dir($dir)) ? $dir : null;
	}

	/**
	 * Make the cutout of a person's current icon, unless there is one already
	 * or it was already applied as their icon
	 * @method make
	 * @static
	 * @param {Users_User} $user
	 * @return {string} "made", "exists", "skipped" or "failed" (which is logged)
	 */
	static function make($user)
	{
		$dir = self::iconDir($user);
		if (!$dir or !($source = AI_Face::largestIcon($dir))) {
			return 'skipped';
		}
		if (self::isApplied($dir)) {
			return 'exists';
		}
		$file = $dir . DS . self::FILENAME;
		if (file_exists($file)) {
			self::useAsIcon($user, $dir);
			return 'exists';
		}
		// only one process at a time pays for the same picture
		$lock = fopen($dir . DS . 'cutout.lock', 'c');
		if (!$lock or !flock($lock, LOCK_EX | LOCK_NB)) {
			return 'skipped';
		}
		$status = 'failed';
		try {
			$adapter = Q_Config::get('AI', 'image', 'adapter',
				Q_Config::get('AI', 'image', 'default', 'openai'));
			if (!($ai = AI_Image::create($adapter))) {
				throw new Exception("no image adapter named $adapter");
			}
			$options = array(
				'images' => array(file_get_contents($source)),
				'format' => 'png',
				'background' => 'transparent',
				'size' => Q_Config::get('AI', 'image', 'faceSize', '1024x1024')
			);
			// otherwise the adapter uses its own configured model and timeout
			foreach (array('model', 'timeout') as $key) {
				if ($value = Q_Config::get('AI', 'image', $key, null)) {
					$options[$key] = $value;
				}
			}
			$result = $ai->generate(AI_Image::promptFace(), $options);
			if (empty($result['data'])) {
				throw new Exception(json_encode(Q::ifset($result, 'error', 'no image returned')));
			}
			// write under another name first, so a half-written file is never seen
			if (!file_put_contents("$file.tmp", $result['data']) or !rename("$file.tmp", $file)) {
				throw new Exception("could not write $file");
			}
			$status = 'made';
		} catch (Exception $e) {
			Q::log("AI_Cutout: {$user->id}: " . $e->getMessage(), 'warnings');
		}
		if ($status === 'made') {
			self::useAsIcon($user, $dir);
		}
		flock($lock, LOCK_UN);
		fclose($lock);
		@unlink($dir . DS . 'cutout.lock');
		return $status;
	}

	/**
	 * Whether this folder was made from a cutout, or its cutout was already applied as an icon
	 * @method isApplied
	 * @static
	 * @param {string} $dir An icon folder
	 * @return {boolean}
	 */
	static function isApplied($dir)
	{
		return substr($dir, -strlen(self::SUFFIX)) === self::SUFFIX
			or is_dir($dir . self::SUFFIX)
			// folders written by earlier versions of this class
			or file_exists($dir . DS . 'original.png')
			or file_exists($dir . DS . 'cutout.applied');
	}

	/**
	 * If "AI": {"image": {"cutoutAsIcon": true}}, point the person's icon at a "-nobg" folder made from the cutout.
	 * Does nothing if it was already done, or if the person changed their icon in the meantime.
	 * @method useAsIcon
	 * @static
	 * @param {Users_User} $user
	 * @param {string} $dir The icon folder which has cutout.png
	 * @return {boolean} Whether the icon was changed
	 */
	static function useAsIcon($user, $dir)
	{
		if (!Q_Config::get('AI', 'image', 'cutoutAsIcon', false)
		or self::isApplied($dir)) {
			return false;
		}
		try {
			if (!($image = @imagecreatefrompng($dir . DS . self::FILENAME))) {
				throw new Exception("could not read the cutout");
			}
			// the person may have uploaded another picture while the model was working
			$current = Users_User::select()->where(array('id' => $user->id))->caching(false)->fetchDbRow();
			if (!$current or $current->icon !== $user->icon) {
				return false;
			}
			// built under another name first, so a half-made folder never counts as done
			$new = $dir . self::SUFFIX;
			$tmp = "$new.tmp";
			if (!is_dir($tmp) and !mkdir($tmp, fileperms($dir) & 0777)) {
				throw new Exception("could not create $tmp");
			}
			$width = imagesx($image);
			$height = imagesy($image);
			foreach (Q_Image::getSizes('Users/icon') as $size => $name) {
				$parts = explode('x', (string)$size);
				$w = (int)$parts[0];
				$h = isset($parts[1]) ? (int)$parts[1] : $w;
				$w = $w ? $w : (int)round($width * $h / $height);
				$h = $h ? $h : (int)round($height * $w / $width);
				$resized = imagecreatetruecolor($w, $h);
				imagealphablending($resized, false); // keep the background transparent
				imagesavealpha($resized, true);
				imagecopyresampled($resized, $image, 0, 0, 0, 0, $w, $h, $width, $height);
				if (!imagepng($resized, $tmp . DS . $name)) {
					throw new Exception("could not write $name");
				}
			}
			if (!copy($dir . DS . self::FILENAME, $tmp . DS . self::FILENAME)
			or !rename($tmp, $new)) {
				throw new Exception("could not write $new");
			}
			$current->icon .= self::SUFFIX;
			$current->save(); // the Streams hook updates the avatars and Streams/user/icon
			$user->icon = $current->icon;
			return true;
		} catch (Exception $e) {
			Q::log("AI_Cutout: {$user->id}: " . $e->getMessage(), 'warnings');
			return false;
		}
	}

	/**
	 * Ask Node to get the cutout from the image model, so nothing in PHP has to wait for it.
	 * Node writes cutout.png and then calls AI/webhook/image/cutout, where it is applied.
	 * @method send
	 * @static
	 * @param {Users_User} $user
	 * @return {string|boolean} The job id, or false if Node couldn't be reached
	 *  or there is nothing to ask for
	 */
	static function send($user)
	{
		$dir = self::iconDir($user);
		if (!$dir or !($source = AI_Face::largestIcon($dir))
		or self::isApplied($dir) or file_exists($dir . DS . self::FILENAME)) {
			return false;
		}
		$data = array(
			'Q/method' => 'AI/Image/cutout',
			'adapter' => Q_Config::get('AI', 'image', 'adapter',
				Q_Config::get('AI', 'image', 'default', 'openai')),
			'prompt' => AI_Image::promptFace(),
			'source' => $source,
			'file' => $dir . DS . self::FILENAME,
			'size' => Q_Config::get('AI', 'image', 'faceSize', '1024x1024')
		);
		foreach (array('model', 'timeout') as $key) {
			if ($value = Q_Config::get('AI', 'image', $key, null)) {
				$data[$key] = $value;
			}
		}
		return Q_Utils::sendToNode($data, null, array(
			'job' => true,
			'webhook' => 'AI/webhook/image/cutout',
			'echo' => array('userId' => $user->id, 'icon' => $user->icon)
		));
	}

	/**
	 * Have a person's cutout made without their upload waiting for it: by Node if it can be reached,
	 * otherwise by a separate PHP process. Node has to have called AI.listen() to take the job.
	 * Set "AI": {"image": {"php": "/path/to/php"}} if the command line PHP is somewhere unusual.
	 * @method queue
	 * @static
	 * @param {string} $userId
	 */
	static function queue($userId)
	{
		$user = Users_User::fetch($userId);
		if ($user and $jobId = self::send($user)) {
			self::log("sent {$userId} to Node as $jobId");
			return;
		}
		$php = Q_Config::get('AI', 'image', 'php', PHP_BINDIR . DS . 'php');
		$command = implode(' ', array_map('escapeshellarg', array(
			$php, AI_PLUGIN_DIR . DS . 'scripts' . DS . 'AI' . DS . 'cutouts.php', APP_DIR, $userId
		)));
		// keep what the other process says, since nobody is watching it
		$log = self::log($command);
		exec("$command >> " . escapeshellarg($log) . " 2>&1 &");
	}

	/**
	 * Add a line to files/AI/cutouts.log
	 * @method log
	 * @static
	 * @param {string} $line
	 * @return {string} The file which can be written to
	 */
	static function log($line)
	{
		$dir = APP_FILES_DIR . DS . 'AI';
		if (!is_dir($dir)) {
			@mkdir($dir, 0775, true);
		}
		$log = $dir . DS . 'cutouts.log';
		if (@file_put_contents($log, date('c') . " $line\n", FILE_APPEND) === false) {
			Q::log("AI_Cutout: cannot write $log", 'warnings');
			return '/dev/null';
		}
		return $log;
	}

	/**
	 * Make the missing cutouts for everyone who has a picture of their own.
	 * Safe to stop and run again.
	 * @method existing
	 * @static
	 * @param {integer} [$limit=0] Stop after this many model calls; 0 means no limit
	 * @return {array} How many were "made", "exists", "skipped" and "failed"
	 */
	static function existing($limit = 0)
	{
		set_time_limit(0);
		$counts = array('made' => 0, 'exists' => 0, 'skipped' => 0, 'failed' => 0);
		$after = '';
		while (true) {
			$users = Users_User::select()
				->where(array('id >' => $after))
				->orderBy('id')->limit(100)
				->fetchDbRows();
			if (!$users) {
				return $counts;
			}
			foreach ($users as $user) {
				$after = $user->id;
				if (Users::isCommunityId($user->id)) {
					continue;
				}
				$status = self::make($user);
				++$counts[$status];
				if ($status === 'made' or $status === 'failed') {
					echo "  cutout $status: {$user->id}" . PHP_EOL;
					if ($limit and $counts['made'] + $counts['failed'] >= $limit) {
						return $counts;
					}
				}
			}
		}
	}
}