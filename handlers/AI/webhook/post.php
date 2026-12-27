<?php

function AI_webhook_post()
{
    $uri = Q_Dispatcher::uri();
    $platform = $appId = null;
    $headerValue = Q::ifset($_SERVER, 'HTTP_X_WEBHOOK_SECRET', null);
    if ($headerValue) {
        // an outside service, which was given the secret for a platform and app
        list($platform, $appId) = explode('-', $headerValue);
        if ($headerValue !== Users::secretToken($platform, $appId)) {
            throw new Users_Exception_NotAuthorized();
        }
    } else {
        // otherwise only our own Node process, which signs with Q/internal/secret.
        // PHP turned the dots in the names it signed into underscores, so turn them back.
        $data = array_merge($_GET, $_POST);
        foreach (array('jobId', 'echo') as $name) {
            if (isset($data["Q_$name"])) {
                $data["Q.$name"] = $data["Q_$name"];
                unset($data["Q_$name"]);
            }
        }
        if (!Q_Config::get('Q', 'internal', 'secret', null)
        or !Q_Valid::signature(false, $data)) {
            throw new Users_Exception_NotAuthorized();
        }
    }
    // action.php keeps only the module and action of the path, so read the rest from it
    $type = $uri->type;
    $task = $uri->task;
    if (!$type or !$task) {
        $parts = explode('/', (string)Q_Request::tail());
        $type = Q::ifset($parts, 2, null);
        $task = Q::ifset($parts, 3, null);
        $task = explode('?', (string)$task);
        $task = reset($task);
    }
    if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$type)
    or !preg_match('/^[A-Za-z0-9_]+$/', (string)$task)) {
        throw new Users_Exception_NotAuthorized();
    }
    if ($headerValue) {
        // outside services give up quickly, while our own Node reads the answer as JSON
        Q_Response::flushEarly();
    }
    Q::event("AI/webhook/{$type}/{$task}", compact(
        'platform', 'appId'
    ));
}