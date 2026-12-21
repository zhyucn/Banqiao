<?php

declare(strict_types=1);

namespace Banqiao\System\Controllers;

use Banqiao\System\Auth;
use Banqiao\System\View;

/**
 * 后台控制器基类：统一鉴权与视图渲染。
 */
abstract class AdminBaseController
{
    /** @var array<string, mixed> */
    protected array $adminUser;

    public function __construct()
    {
        $this->adminUser = Auth::requireAdmin();
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $template, array $data = [], string $title = '后台'): string
    {
        return View::admin($template, array_merge($data, ['adminUser' => $this->adminUser]), $title);
    }
}
