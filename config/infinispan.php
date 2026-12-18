<?php

// The connection the cache store and the session driver share, and the
// Infinispan caches they use. Each value can be set from the environment.

return [

    // Seed servers as host:port, separated by commas. The client discovers
    // the rest of a cluster and routes each key to the node that owns it.
    'servers' => env('INFINISPAN_SERVERS', '127.0.0.1:11222'),

    // Without a username, the client does not authenticate.
    'username' => env('INFINISPAN_USERNAME'),
    'password' => env('INFINISPAN_PASSWORD'),

    // SCRAM-SHA-512, SCRAM-SHA-256, DIGEST-SHA-256, PLAIN or EXTERNAL.
    // SCRAM-SHA-256 and EXTERNAL need version 0.10.1 or later of the
    // extension. Use PLAIN only over TLS. EXTERNAL takes no username: it
    // authenticates with the TLS client certificate.
    'sasl_mechanism' => env('INFINISPAN_SASL_MECHANISM', 'SCRAM-SHA-512'),

    'tls' => [
        'enabled' => env('INFINISPAN_TLS', false),
        // The name the server certificate must carry; the first server's
        // host by default.
        'server_name' => env('INFINISPAN_TLS_SERVER_NAME'),
        // A PEM file with the CA certificates to trust. Without it, the
        // operating system's trust store is used.
        'ca_file' => env('INFINISPAN_TLS_CA'),
        // A client certificate and its key, for mutual TLS.
        'cert_file' => env('INFINISPAN_TLS_CERT'),
        'key_file' => env('INFINISPAN_TLS_KEY'),
    ],

    // Seconds allowed for connecting and for each operation.
    'timeout' => env('INFINISPAN_TIMEOUT', 5),

    // How often a failed operation is retried on another node; the
    // client's default when not set.
    'max_retries' => env('INFINISPAN_MAX_RETRIES'),

    // `basic` sends every request to the servers above, for a server whose
    // announced address the application cannot reach, such as one in a
    // container under Docker Desktop, Podman without root or WSL. Needs
    // version 0.8 of the extension; the client's default when not set.
    'intelligence' => env('INFINISPAN_INTELLIGENCE'),

    // The caches the cache store, its atomic locks and the session driver
    // use. They must exist on the server.
    'cache' => env('INFINISPAN_CACHE', 'laravel-cache'),
    'lock_cache' => env('INFINISPAN_LOCK_CACHE', 'laravel-locks'),
    'session_cache' => env('INFINISPAN_SESSION_CACHE', 'laravel-sessions'),

    // The configuration `php artisan infinispan:caches` creates those
    // caches with, in XML, JSON or YAML. A distributed cache works on one
    // server and on a cluster.
    'cache_configuration' => env(
        'INFINISPAN_CACHE_CONFIGURATION',
        '<distributed-cache><encoding media-type="application/octet-stream"/></distributed-cache>',
    ),

];
