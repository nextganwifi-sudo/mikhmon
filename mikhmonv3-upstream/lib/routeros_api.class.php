<?php
/*****************************
 *
 * RouterOS PHP API class v1.6
 * Author: Denis Basta
 * Contributors:
 *    Nick Barnes
 *    Ben Menking (ben [at] infotechsc [dot] com)
 *    Jeremy Jefferson (http://jeremyj.com)
 *    Cristian Deluxe (djcristiandeluxe [at] gmail [dot] com)
 *    Mikhail Moskalev (mmv.rus [at] gmail [dot] com)
 *
 * http://www.mikrotik.com
 * http://wiki.mikrotik.com/wiki/API_PHP_class
 *
 ******************************/

class RouterosAPI
{
    var $debug     = false; //  Show debug information
    var $connected = false; //  Connection state
    var $port      = 8728;  //  Port to connect to (default 8729 for ssl)
    var $ssl       = false; //  Connect using SSL (must enable api-ssl in IP/Services)
    var $timeout   = 30;    // API connect/read timeout for high-latency or busy routers
    var $attempts  = 1;     //  Connection attempt count (1 attempt prevents worker pool starvation)
    var $delay     = 0;     //  Delay between connection attempts in seconds

    var $socket;            //  Variable for storing socket resource
    var $error_no;          //  Variable for storing connection error number, if any
    var $error_str;         //  Variable for storing connection error text, if any
    var $last_error = '';   //  Human-readable reason when connect() fails
    var $is_virtual = false; // Built-in Virtual RouterOS Test Lab
    var $virtual_router = null;

    /* Check, can be var used in foreach  */
    public function isIterable($var)
    {
        return $var !== null
                && (is_array($var)
                || $var instanceof Traversable
                || $var instanceof Iterator
                || $var instanceof IteratorAggregate
                );
    }

    /**
     * Print text for debug purposes
     *
     * @param string      $text       Text to print
     *
     * @return void
     */
    public function debug($text)
    {
        if ($this->debug) {
            echo $text . "\n";
        }
    }


    /**
     *
     *
     * @param string        $length
     *
     * @return void
     */
    public function encodeLength($length)
    {
        if ($length < 0x80) {
            $length = chr($length);
        } elseif ($length < 0x4000) {
            $length |= 0x8000;
            $length = chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        } elseif ($length < 0x200000) {
            $length |= 0xC00000;
            $length = chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        } elseif ($length < 0x10000000) {
            $length |= 0xE0000000;
            $length = chr(($length >> 24) & 0xFF) . chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        } elseif ($length >= 0x10000000) {
            $length = chr(0xF0) . chr(($length >> 24) & 0xFF) . chr(($length >> 16) & 0xFF) . chr(($length >> 8) & 0xFF) . chr($length & 0xFF);
        }

        return $length;
    }


    /**
     * Login to RouterOS using the RouterOS Binary API only.
     *
     * @param string $ip Hostname/IP, optionally followed by :port
     * @param string $login RouterOS API username
     * @param string $password RouterOS API password
     * @return boolean
     */
    public function connect($ip, $login, $password)
    {
        $this->last_error = '';
        $rawIp = trim((string)$ip);
        if ($rawIp === '') {
            $this->connected = false;
            $this->last_error = 'Router IP / Hostname is empty in router configuration.';
            return false;
        }

        $rawHost = $rawIp;
        if (strpos($rawHost, ':') !== false) {
            $hParts = explode(':', $rawHost, 2);
            $rawHost = $hParts[0];
        }

        // Auto-detect Virtual Test Router (e.g. 127.0.0.2, 127.0.0.1, localhost, mock, virtual, simulator)
        if ($rawHost === '127.0.0.2' || $rawHost === '127.0.0.1' || $rawHost === 'localhost' || stripos($rawHost, 'mock') !== false || stripos($rawHost, 'virtual') !== false || stripos($rawHost, 'simulator') !== false || stripos($rawIp, 'demo') !== false) {
            require_once(__DIR__ . '/../include/virtual_router.php');
            $this->is_virtual = true;
            $this->connected = true;
            $this->last_error = '';
            $sessionKey = isset($_GET['session']) && $_GET['session'] !== ''
                ? $_GET['session']
                : (isset($_POST['router']) && $_POST['router'] !== ''
                    ? $_POST['router']
                    : (isset($_POST['session']) && $_POST['session'] !== ''
                        ? $_POST['session']
                        : (isset($GLOBALS['session']) && is_string($GLOBALS['session']) && $GLOBALS['session'] !== ''
                            ? $GLOBALS['session']
                            : (isset($_SESSION['session']) && $_SESSION['session'] !== '' ? $_SESSION['session'] : 'Local'))));
            $this->virtual_router = new VirtualRouterOS($sessionKey);
            return true;
        }

        // Router connections use the binary API only. Normalize URL-shaped legacy
        // host values into host[:api-port] before opening the API socket.
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $rawIp, $schemeMatch)) {
            $rawIp = substr($rawIp, strlen($schemeMatch[0]));
            if (preg_match('/:\\d+$/', $rawIp, $portMatch) && (int)substr($portMatch[0], 1) === 22) {
                $rawIp = substr($rawIp, 0, -strlen($portMatch[0]));
            }
        }

        $apiHost = $rawIp;
        $apiPort = $this->port;
        if (strpos($rawIp, ':') !== false) {
            $hp = explode(':', $rawIp, 2);
            $apiHost = $hp[0];
            if ($hp[1] !== '' && is_numeric($hp[1])) {
                $apiPort = (int)$hp[1];
            }
        }

        for ($attempt = 1; $attempt <= $this->attempts; $attempt++) {
            $this->connected = false;
            $protocol = ($this->ssl ? 'ssl://' : '');
            $context = stream_context_create(array('ssl' => array(
                'ciphers' => 'ADH:ALL',
                'verify_peer' => false,
                'verify_peer_name' => false
            )));
            $this->debug('Connection attempt #' . $attempt . ' to ' . $protocol . $apiHost . ':' . $apiPort . '...');
            $this->socket = @stream_socket_client(
                $protocol . $apiHost . ':' . $apiPort,
                $this->error_no,
                $this->error_str,
                $this->timeout,
                STREAM_CLIENT_CONNECT,
                $context
            );

            if ($this->socket) {
                @socket_set_timeout($this->socket, $this->timeout);
                $this->write('/login', false);
                $this->write('=name=' . $login, false);
                $this->write('=password=' . $password);
                $response = $this->read(false);

                if (isset($response[0]) && $response[0] === '!done') {
                    if (!isset($response[1])) {
                        $this->connected = true;
                        $this->last_error = '';
                        break;
                    }
                    $matches = array();
                    if (preg_match_all('/[^=]+/i', $response[1], $matches)
                        && isset($matches[0][0], $matches[0][1])
                        && $matches[0][0] === 'ret'
                        && strlen($matches[0][1]) === 32) {
                        $this->write('/login', false);
                        $this->write('=name=' . $login, false);
                        $this->write('=response=00' . md5(chr(0) . $password . pack('H*', $matches[0][1])));
                        $response = $this->read(false);
                        if (isset($response[0]) && $response[0] === '!done') {
                            $this->connected = true;
                            $this->last_error = '';
                            break;
                        }
                    }
                }
                $trapMsg = '';
                if (is_array($response)) {
                    foreach ($response as $line) {
                        if (is_string($line) && strpos($line, '=message=') === 0) {
                            $trapMsg = substr($line, strlen('=message='));
                            break;
                        }
                    }
                }
                if ($trapMsg !== '') {
                    $this->last_error = "RouterOS API login rejected on {$apiHost}:{$apiPort} for user '{$login}': {$trapMsg}";
                } else {
                    $this->last_error = "RouterOS API login failed on {$apiHost}:{$apiPort} for user '{$login}' (Wrong API username/password or user lacks API permission)";
                }
                fclose($this->socket);
                $this->socket = null;
            } else {
                $errStr = trim((string)$this->error_str);
                $errNo = (int)$this->error_no;
                if ($errNo === 110 || stripos($errStr, 'timed out') !== false) {
                    $this->last_error = "Connection timed out to {$apiHost}:{$apiPort} (Router offline, wrong IP, or API port {$apiPort} blocked by firewall)";
                } elseif ($errNo === 111 || stripos($errStr, 'refused') !== false) {
                    $this->last_error = "Connection refused by {$apiHost}:{$apiPort} (MikroTik IP -> Services -> api port {$apiPort} is disabled or changed)";
                } elseif (stripos($errStr, 'getaddrinfo') !== false || stripos($errStr, 'Name or service not known') !== false) {
                    $this->last_error = "DNS / Hostname lookup failed for '{$apiHost}' (Invalid router IP or domain name)";
                } elseif (stripos($errStr, 'No route to host') !== false || stripos($errStr, 'unreachable') !== false) {
                    $this->last_error = "Network unreachable to {$apiHost}:{$apiPort} (Router or VPN tunnel is disconnected)";
                } else {
                    $this->last_error = "Cannot reach RouterOS API at {$apiHost}:{$apiPort}" . ($errStr !== '' ? " — {$errStr} (code {$errNo})" : " (Port {$apiPort} unreachable)");
                }
            }
            if ($this->delay > 0) { sleep($this->delay); }
        }

        $this->debug($this->connected ? 'Connected...' : 'Error...');
        return $this->connected;
    }

    /**
     * Disconnect from RouterOS
     *
     * @return void
     */
    public function disconnect()
    {
        if ($this->is_virtual) {
            $this->connected = false;
            return;
        }
        // let's make sure this socket is still valid.  it may have been closed by something else
        if( is_resource($this->socket) ) {
            fclose($this->socket);
        }
        $this->connected = false;
        $this->debug('Disconnected...');
    }


    /**
     * Parse response from Router OS
     *
     * @param array       $response   Response data
     *
     * @return array                  Array with parsed data
     */
    public function parseResponse($response)
    {
        if (is_array($response)) {
            $PARSED      = array();
            $CURRENT     = null;
            $singlevalue = null;
            foreach ($response as $x) {
                if (in_array($x, array('!fatal','!re','!trap'))) {
                    if ($x == '!re') {
                        $CURRENT =& $PARSED[];
                    } else {
                        $CURRENT =& $PARSED[$x][];
                    }
                } elseif ($x != '!done') {
                    // RouterOS API words are =key=value. Split only at the
                    // first separator after the key; script values (on-login /
                    // on-event) legitimately contain many additional '=' signs.
                    $word = $x;
                    if (isset($word[0]) && $word[0] === '=') {
                        $word = substr($word, 1);
                    }
                    $separator = strpos($word, '=');
                    if ($separator !== false) {
                        $key = substr($word, 0, $separator);
                        $value = substr($word, $separator + 1);
                        if ($key === 'ret') {
                            $singlevalue = $value;
                        }
                        $CURRENT[$key] = $value;
                    }
                }
            }

            if (empty($PARSED) && !is_null($singlevalue)) {
                $PARSED = $singlevalue;
            }

            return $PARSED;
        } else {
            return array();
        }
    }


    /**
     * Parse response from Router OS
     *
     * @param array       $response   Response data
     *
     * @return array                  Array with parsed data
     */
    public function parseResponse4Smarty($response)
    {
        if (is_array($response)) {
            $PARSED      = array();
            $CURRENT     = null;
            $singlevalue = null;
            foreach ($response as $x) {
                if (in_array($x, array('!fatal','!re','!trap'))) {
                    if ($x == '!re') {
                        $CURRENT =& $PARSED[];
                    } else {
                        $CURRENT =& $PARSED[$x][];
                    }
                } elseif ($x != '!done') {
                    // RouterOS API words are =key=value. Split only at the
                    // first separator after the key; script values (on-login /
                    // on-event) legitimately contain many additional '=' signs.
                    $word = $x;
                    if (isset($word[0]) && $word[0] === '=') {
                        $word = substr($word, 1);
                    }
                    $separator = strpos($word, '=');
                    if ($separator !== false) {
                        $key = substr($word, 0, $separator);
                        $value = substr($word, $separator + 1);
                        if ($key === 'ret') {
                            $singlevalue = $value;
                        }
                        $CURRENT[$key] = $value;
                    }
                }
            }
            foreach ($PARSED as $key => $value) {
                $PARSED[$key] = $this->arrayChangeKeyName($value);
            }
            return $PARSED;
            if (empty($PARSED) && !is_null($singlevalue)) {
                $PARSED = $singlevalue;
            }
        } else {
            return array();
        }
    }


    /**
     * Change "-" and "/" from array key to "_"
     *
     * @param array       $array      Input array
     *
     * @return array                  Array with changed key names
     */
    public function arrayChangeKeyName(&$array)
    {
        if (is_array($array)) {
            foreach ($array as $k => $v) {
                $tmp = str_replace("-", "_", $k);
                $tmp = str_replace("/", "_", $tmp);
                if ($tmp) {
                    $array_new[$tmp] = $v;
                } else {
                    $array_new[$k] = $v;
                }
            }
            return $array_new;
        } else {
            return $array;
        }
    }


    /**
     * Read exactly the requested number of bytes, failing on timeout/EOF.
     * This prevents an empty fread() from leaving the PHP worker in an endless loop.
     */
    protected function readExactBytes($length)
    {
        $length = (int)$length;
        if ($length <= 0) { return ''; }
        if (!is_resource($this->socket)) {
            throw new Exception('RouterOS API socket is not available');
        }

        $buffer = '';
        $deadline = microtime(true) + max(1, (int)$this->timeout) + 1;
        while (strlen($buffer) < $length) {
            $chunk = @fread($this->socket, $length - strlen($buffer));
            if ($chunk === false) {
                throw new Exception('RouterOS API socket read failed');
            }
            if ($chunk === '') {
                $meta = @stream_get_meta_data($this->socket);
                if (!empty($meta['timed_out'])) {
                    throw new Exception('RouterOS API read timed out');
                }
                if (!empty($meta['eof']) || @feof($this->socket)) {
                    throw new Exception('RouterOS API connection closed by peer');
                }
                if (microtime(true) >= $deadline) {
                    throw new Exception('RouterOS API read timed out');
                }
                usleep(1000);
                continue;
            }
            $buffer .= $chunk;
            // Reset the idle deadline only when bytes arrive.
            $deadline = microtime(true) + max(1, (int)$this->timeout) + 1;
        }
        return $buffer;
    }

    /**
     * Read data from Router OS.
     * Returns an empty array on a closed/timed-out socket rather than hanging a PHP worker.
     *
     * @param boolean $parse Parse the data? default: true
     * @return array
     */
    public function read($parse = true)
    {
        $RESPONSE = array();
        $receiveddone = false;
        try {
            while (true) {
                $BYTE = ord($this->readExactBytes(1));
                $LENGTH = 0;
                if ($BYTE & 128) {
                    if (($BYTE & 192) == 128) {
                        $LENGTH = (($BYTE & 63) << 8) + ord($this->readExactBytes(1));
                    } elseif (($BYTE & 224) == 192) {
                        $LENGTH = (($BYTE & 31) << 8) + ord($this->readExactBytes(1));
                        $LENGTH = ($LENGTH << 8) + ord($this->readExactBytes(1));
                    } elseif (($BYTE & 240) == 224) {
                        $LENGTH = (($BYTE & 15) << 8) + ord($this->readExactBytes(1));
                        $LENGTH = ($LENGTH << 8) + ord($this->readExactBytes(1));
                        $LENGTH = ($LENGTH << 8) + ord($this->readExactBytes(1));
                    } else {
                        $LENGTH = ord($this->readExactBytes(1));
                        $LENGTH = ($LENGTH << 8) + ord($this->readExactBytes(1));
                        $LENGTH = ($LENGTH << 8) + ord($this->readExactBytes(1));
                        $LENGTH = ($LENGTH << 8) + ord($this->readExactBytes(1));
                    }
                } else {
                    $LENGTH = $BYTE;
                }

                $_ = ($LENGTH > 0) ? $this->readExactBytes($LENGTH) : '';
                if ($LENGTH > 0) {
                    $RESPONSE[] = $_;
                    $this->debug('>>> [' . strlen($_) . '/' . $LENGTH . '] bytes read.');
                }
                if ($_ === '!done') { $receiveddone = true; }

                $STATUS = @stream_get_meta_data($this->socket);
                $unreadBytes = isset($STATUS['unread_bytes']) ? (int)$STATUS['unread_bytes'] : 0;
                if ($LENGTH > 0) {
                    $this->debug('>>> [' . $LENGTH . ', ' . $unreadBytes . ']' . $_);
                }
                if ((!$this->connected && !$unreadBytes) || ($this->connected && !$unreadBytes && $receiveddone)) {
                    break;
                }
            }
        } catch (Exception $e) {
            $this->error_str = 'RouterOS API read failed: ' . $e->getMessage();
            // Log transport failures for diagnosis without exposing router credentials.
            error_log('[RouterOS API] ' . $this->error_str);
            $this->connected = false;
            return array();
        }

        if ($parse) {
            $RESPONSE = $this->parseResponse($RESPONSE);
        }
        return $RESPONSE;
    }

    /**
     * Write (send) data to Router OS
     *
     * @param string      $command    A string with the command to send
     * @param mixed       $param2     If we set an integer, the command will send this data as a "tag"
     *                                If we set it to boolean true, the funcion will send the comand and finish
     *                                If we set it to boolean false, the funcion will send the comand and wait for next command
     *                                Default: true
     *
     * @return boolean                Return false if no command especified
     */
    public function write($command, $param2 = true)
    {
        if ($command) {
            // A RouterOS API argument may legitimately contain newlines,
            // especially multiline Hotspot on-login and Scheduler on-event
            // scripts. Each write() call is already one API word/sentence;
            // splitting on newline corrupts the script after its first line.
            $com = trim($command);
            fwrite($this->socket, $this->encodeLength(strlen($com)) . $com);
            $this->debug('<<< [' . strlen($com) . '] ' . $com);

            if (gettype($param2) == 'integer') {
                fwrite($this->socket, $this->encodeLength(strlen('.tag=' . $param2)) . '.tag=' . $param2 . chr(0));
                $this->debug('<<< [' . strlen('.tag=' . $param2) . '] .tag=' . $param2);
            } elseif (gettype($param2) == 'boolean') {
                fwrite($this->socket, ($param2 ? chr(0) : ''));
            }

            return true;
        } else {
            return false;
        }
    }


    /**
     * Write (send) data to Router OS
     *
     * @param string      $com        A string with the command to send
     * @param array       $arr        An array with arguments or queries
     *
     * @return array                  Array with parsed
     */
    public function comm($com, $arr = array())
    {
        if ($this->is_virtual && $this->virtual_router) {
            return $this->virtual_router->execute($com, $arr);
        }
        if (!$this->connected || !is_resource($this->socket)) {
            return array();
        }
        $count = count($arr);
        $this->write($com, !$arr);
        $i = 0;
        if ($this->isIterable($arr)) {
            foreach ($arr as $k => $v) {
                switch ($k[0]) {
                    case "?":
                        $el = "$k=$v";
                        break;
                    case "~":
                        $el = "$k~$v";
                        break;
                    default:
                        $el = "=$k=$v";
                        break;
                }

                $last = ($i++ == $count - 1);
                $this->write($el, $last);
            }
        }

        return $this->read();
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}

// encrypt decript

function encrypt($string, $key=128) {
	$result = '';
	for($i=0, $k= strlen($string); $i<$k; $i++) {
		$char = substr($string, $i, 1);
		$keychar = substr($key, ($i % strlen($key))-1, 1);
		$char = chr(ord($char)+ord($keychar));
		$result .= $char;
	}
	return base64_encode($result);
}
function decrypt($string, $key=128) {
	$result = '';
	$string = base64_decode($string);
	for($i=0, $k=strlen($string); $i< $k ; $i++) {
		$char = substr($string, $i, 1);
		$keychar = substr($key, ($i % strlen($key))-1, 1);
		$char = chr(ord($char)-ord($keychar));
		$result .= $char;
	}
	return $result;
}

// Reformat date time MikroTik
// by Laksamadi Guko

function formatInterval($dtm){
$val_convert = $dtm;
$new_format = str_replace("s", "", str_replace("m", "m ", str_replace("h", "h ", str_replace("d", "d ", str_replace("w", "w ", $val_convert)))));
return $new_format;
}

function formatDTM($dtm){
if(substr($dtm, 1,1) == "d" || substr($dtm, 2,1) == "d"){
    $day = explode("d",$dtm)[0]."d";
    $day = str_replace("d", "d ", str_replace("w", "w ", $day));
    $dtm = explode("d",$dtm)[1];
}elseif(substr($dtm, 1,1) == "w" && substr($dtm, 3,1) == "d" || substr($dtm, 2,1) == "w" && substr($dtm, 4,1) == "d"){
    $day = explode("d",$dtm)[0]."d";
    $day = str_replace("d", "d ", str_replace("w", "w ", $day));
    $dtm = explode("d",$dtm)[1];
}elseif (substr($dtm, 1,1) == "w" || substr($dtm, 2,1) == "w" ) {
    $day = explode("w",$dtm)[0]."w";
    $day = str_replace("d", "d ", str_replace("w", "w ", $day));
    $dtm = explode("w",$dtm)[1];
}

// secs
if(strlen($dtm) == "2" && substr($dtm, -1) == "s"){
    $format = $day." 00:00:0".substr($dtm, 0,-1);
}elseif(strlen($dtm) == "3" && substr($dtm, -1) == "s"){
    $format = $day." 00:00:".substr($dtm, 0,-1);
//minutes
}elseif(strlen($dtm) == "2" && substr($dtm, -1) == "m"){
    $format = $day." 00:0".substr($dtm, 0,-1).":00";
}elseif(strlen($dtm) == "3" && substr($dtm, -1) == "m"){
    $format = $day." 00:".substr($dtm, 0,-1).":00";
//hours
}elseif(strlen($dtm) == "2" && substr($dtm, -1) == "h"){
    $format = $day." 0".substr($dtm, 0,-1).":00:00";
}elseif(strlen($dtm) == "3" && substr($dtm, -1) == "h"){
    $format = $day." ".substr($dtm, 0,-1).":00:00";
 
//minutes -secs
}elseif(strlen($dtm) == "4" && substr($dtm, -1) == "s" && substr($dtm,1,-2) == "m"){
    $format = $day." "."00:0".substr($dtm, 0,1).":0".substr($dtm, 2,-1);
}elseif(strlen($dtm) == "5" && substr($dtm, -1) == "s" && substr($dtm,1,-3) == "m"){
    $format = $day." "."00:0".substr($dtm, 0,1).":".substr($dtm, 2,-1);
}elseif(strlen($dtm) == "5" && substr($dtm, -1) == "s" && substr($dtm,2,-2) == "m"){
    $format = $day." "."00:".substr($dtm, 0,2).":0".substr($dtm, 3,-1);
}elseif(strlen($dtm) == "6" && substr($dtm, -1) == "s" && substr($dtm,2,-3) == "m"){
    $format = $day." "."00:".substr($dtm, 0,2).":".substr($dtm, 3,-1);

//hours -secs
}elseif(strlen($dtm) == "4" && substr($dtm, -1) == "s" && substr($dtm,1,-2) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":00:0".substr($dtm, 2,-1);
}elseif(strlen($dtm) == "5" && substr($dtm, -1) == "s" && substr($dtm,1,-3) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":00:".substr($dtm, 2,-1);
}elseif(strlen($dtm) == "5" && substr($dtm, -1) == "s" && substr($dtm,2,-2) == "h"){
    $format = $day." ".substr($dtm, 0,2).":00:0".substr($dtm, 3,-1);
}elseif(strlen($dtm) == "6" && substr($dtm, -1) == "s" && substr($dtm,2,-3) == "h"){
    $format = $day." ".substr($dtm, 0,2).":00:".substr($dtm, 3,-1);

//hours -secs
}elseif(strlen($dtm) == "4" && substr($dtm, -1) == "m" && substr($dtm,1,-2) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":0".substr($dtm, 2,-1).":00";
}elseif(strlen($dtm) == "5" && substr($dtm, -1) == "m" && substr($dtm,1,-3) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":".substr($dtm, 2,-1).":00";
}elseif(strlen($dtm) == "5" && substr($dtm, -1) == "m" && substr($dtm,2,-2) == "h"){
    $format = $day." ".substr($dtm, 0,2).":0".substr($dtm, 3,-1).":00";
}elseif(strlen($dtm) == "6" && substr($dtm, -1) == "m" && substr($dtm,2,-3) == "h"){
    $format = $day." ".substr($dtm, 0,2).":".substr($dtm, 3,-1).":00";

//hours minutes secs
}elseif(strlen($dtm) == "6" && substr($dtm, -1) == "s" && substr($dtm,3,-2) == "m" && substr($dtm,1,-4) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":0".substr($dtm, 2,-3).":0".substr($dtm, 4,-1);
}elseif(strlen($dtm) == "7" && substr($dtm, -1) == "s" && substr($dtm,3,-3) == "m" && substr($dtm,1,-5) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":0".substr($dtm, 2,-4).":".substr($dtm, 4,-1);
}elseif(strlen($dtm) == "7" && substr($dtm, -1) == "s" && substr($dtm,4,-2) == "m" && substr($dtm,1,-5) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":".substr($dtm, 2,-3).":0".substr($dtm, 5,-1);
}elseif(strlen($dtm) == "8" && substr($dtm, -1) == "s" && substr($dtm,4,-3) == "m" && substr($dtm,1,-6) == "h"){
    $format = $day." 0".substr($dtm, 0,1).":".substr($dtm, 2,-4).":".substr($dtm, 5,-1);
}elseif(strlen($dtm) == "7" && substr($dtm, -1) == "s" && substr($dtm,4,-2) == "m" && substr($dtm,2,-4) == "h"){
    $format = $day." ".substr($dtm, 0,2).":0".substr($dtm, 3,-3).":0".substr($dtm, 5,-1);
}elseif(strlen($dtm) == "8" && substr($dtm, -1) == "s" && substr($dtm,4,-3) == "m" && substr($dtm,2,-5) == "h"){
    $format = $day." ".substr($dtm, 0,2).":0".substr($dtm, 3,-4).":".substr($dtm, 5,-1);
}elseif(strlen($dtm) == "8" && substr($dtm, -1) == "s" && substr($dtm,5,-2) == "m" && substr($dtm,2,-5) == "h"){
    $format = $day." ".substr($dtm, 0,2).":".substr($dtm, 3,-3).":0".substr($dtm, 6,-1);
}elseif(strlen($dtm) == "9" && substr($dtm, -1) == "s" && substr($dtm,5,-3) == "m" && substr($dtm,2,-6) == "h"){
    $format = $day." ".substr($dtm, 0,2).":".substr($dtm, 3,-4).":".substr($dtm, 6,-1);

}else{
    $format = $dtm;
}
return $format;
}


function randN($length) {
	$chars = "23456789";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}

function randUC($length) {
	$chars = "ABCDEFGHJKLMNPRSTUVWXYZ";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}
function randLC($length) {
	$chars = "abcdefghijkmnprstuvwxyz";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}

function randULC($length) {
	$chars = "ABCDEFGHJKLMNPRSTUVWXYZabcdefghijkmnprstuvwxyz";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}

function randNLC($length) {
	$chars = "23456789abcdefghijkmnprstuvwxyz";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}

function randNUC($length) {
	$chars = "23456789ABCDEFGHJKLMNPRSTUVWXYZ";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}

function randNULC($length) {
	$chars = "23456789ABCDEFGHJKLMNPRSTUVWXYZabcdefghijkmnprstuvwxyz";
	$charArray = str_split($chars);
	$charCount = strlen($chars);
	$result = "";
	for($i=1;$i<=$length;$i++)
	{
		$randChar = rand(0,$charCount-1);
		$result .= $charArray[$randChar];
	}
	return $result;
}

?>
