<?php

namespace App\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Soler')]
#[Version('0.1.0')]
#[Instructions(<<<'EOT'
Solerに記帳された会計データをAIクライアントから照会するためのMCPサーバーです。

- 現時点では接続基盤のみを提供し、ツール・リソース・プロンプトはまだ公開していません。
- 将来的に公開する機能も、初期方針として読み取り専用を前提にします。
EOT)]
class SolerServer extends Server
{
    protected array $tools = [
    ];
}
