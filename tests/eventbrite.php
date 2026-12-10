<?php declare(strict_types=1);

namespace MageOsNl {
    function parse_ini_file($filename)
    {
        return ['EVENTBRITE_PRIVATE_TOKEN' => 'test-token'];
    }

    // Replace only the network boundary; streams and JSON parsing remain real.
    function fopen($url, $mode, $useIncludePath, $context)
    {
        $GLOBALS['requests'][] = [$url, stream_context_get_options($context)];
        $response = array_shift($GLOBALS['responses']);
        if ($response === false) {
            return false;
        }
        [$GLOBALS['status'], $body] = $response;
        $stream = \fopen('php://temp', 'r+');
        fwrite($stream, $body);
        rewind($stream);
        return $stream;
    }

    function stream_get_meta_data($stream)
    {
        return ['wrapper_data' => ['HTTP/1.1 ' . $GLOBALS['status'] . ' Response']];
    }
}

namespace {
    require __DIR__ . '/../vendor/autoload.php';

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    function fails(callable $call, string $exception): void
    {
        try {
            $call();
        } catch (\Throwable $error) {
            check($error instanceof $exception, 'Unexpected exception: ' . $error::class);
            return;
        }
        throw new \RuntimeException('Expected ' . $exception);
    }

    check(class_exists(\MageOsNl\Eventbrite::class), 'Local Eventbrite client must exist');
    fails(fn() => new \MageOsNl\Eventbrite(''), \InvalidArgumentException::class);
    $client = new \MageOsNl\Eventbrite('test-token');
    $GLOBALS['responses'] = [[200, '{"id":"123"}'], [401, '{"error":"INVALID_AUTH"}']];
    check($client->canConnect(), 'Successful authentication');
    check(!$client->canConnect(), 'Rejected authentication');
    [$url, $options] = $GLOBALS['requests'][0];
    check($url === 'https://www.eventbriteapi.com/v3/users/me/', 'API URL');
    check(str_contains($options['http']['header'], 'Authorization: Bearer test-token'), 'Bearer authentication');
    check($options['http']['timeout'] === 30, 'Bounded timeout');
    check($options['http']['follow_location'] === 0, 'Do not forward credentials on redirects');

    $GLOBALS['responses'] = [[200, '{"attendees":[]}']];
    check($client->makeRequest('get', 'events/123/attendees/')['body'] === ['attendees' => []], 'Decoded response');
    $GLOBALS['responses'] = [[500, '{"error":"SERVER_ERROR"}']];
    fails(fn() => $client->makeRequest('get', 'events/123/attendees/'), \RuntimeException::class);
    $GLOBALS['responses'] = [[200, 'not json']];
    fails(fn() => $client->makeRequest('get', 'events/123/attendees/'), \RuntimeException::class);
    $GLOBALS['responses'] = [false];
    fails(fn() => $client->makeRequest('get', 'events/123/attendees/'), \RuntimeException::class);
    fails(fn() => $client->makeRequest('post', 'events/123/'), \InvalidArgumentException::class);
    fails(fn() => new \MageOsNl\Eventbrite("token\r\nInjected: header"), \InvalidArgumentException::class);
    $exporter = new \MageOsNl\EventbriteExport();
    $GLOBALS['responses'] = [[401, '{}']];
    check($exporter->getAttendeesByEventId('123') === [], 'Rejected authentication produces no export');
    $attendee = [
        'ticket_class_name' => 'General',
        'profile' => ['name' => 'Alice', 'email' => 'alice@example.com'],
        'quantity' => 1,
    ];
    $second = $attendee;
    $second['profile'] = ['name' => 'Bob', 'email' => 'bob@example.com'];
    $GLOBALS['responses'] = [
        [200, '{}'],
        [200, json_encode(['attendees' => [$attendee], 'pagination' => ['has_more_items' => true, 'continuation' => 'next+page=']])],
        [200, '{}'],
        [200, json_encode(['attendees' => [$second], 'pagination' => ['has_more_items' => false]])],
    ];
    $export = $exporter->getAttendeesByEventId('123');
    check($export['totals']['General'] === 2, 'Totals span all pages');
    check($export['tickets']['General']['bob@example.com']['name'] === 'Bob', 'Attendee grouping preserved');
    check(str_ends_with(end($GLOBALS['requests'])[0], 'continuation=next%2Bpage%3D'), 'Continuation token is encoded');
    $GLOBALS['responses'] = [[200, '{}'], [200, '{"attendees":[],"pagination":{"has_more_items":false}}']];
    check($exporter->getAttendeesByEventId('123') === ['tickets' => [], 'totals' => []], 'Empty event exports safely');
    echo "Eventbrite client checks passed\n";
}
