<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetBalanceSheetTool;
use App\Mcp\Tools\GetProfitLossTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Soler')]
#[Version('0.1.0')]
#[Instructions(<<<'EOT'
Solerに記帳された会計データをAIクライアントから照会するためのMCPサーバーです。

- すべてのツールは読み取り専用です。仕訳の作成・更新・削除はできません。
- 税務上の適否判断は提供しません。返すのは記帳済みデータと集計値のみです。
EOT)]
class SolerServer extends Server
{
    protected array $tools = [
        GetBalanceSheetTool::class,
        GetProfitLossTool::class,
    ];
}
