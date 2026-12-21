<?php

/**
 * 可选的示例内容。仅在安装时勾选“写入示例内容”才会导入。
 *
 * @return array<string, mixed>
 */

declare(strict_types=1);

return [
    'categories' => [
        [
            'name' => '技术手记',
            'slug' => 'tech-notes',
            'description' => '关于 PHP、MySQL 与 Web 开发的实践记录。',
            'sort_order' => 10,
        ],
        [
            'name' => '生活随笔',
            'slug' => 'life-notes',
            'description' => '日常里值得被记住的小事与想法。',
            'sort_order' => 20,
        ],
        [
            'name' => '阅读与思考',
            'slug' => 'reading',
            'description' => '读书笔记，以及阅读带来的慢思考。',
            'sort_order' => 30,
        ],
    ],
    'tags' => [
        ['name' => 'PHP', 'slug' => 'php'],
        ['name' => '安全', 'slug' => 'security'],
        ['name' => 'MySQL', 'slug' => 'mysql'],
        ['name' => '设计', 'slug' => 'design'],
        ['name' => '随笔', 'slug' => 'essay'],
        ['name' => '阅读', 'slug' => 'reading'],
    ],
    'posts' => [
        [
            'category' => 'life-notes',
            'title' => '把博客搭成自己喜欢的样子',
            'slug' => 'post-1',
            'excerpt' => '一个清爽、安静、属于自己的角落，或许就是重新开始写作的最好理由。',
            'tags' => ['设计', '随笔'],
            'days_ago' => 2,
            'content' => '<p>我们每天在信息流里读过很多文字，却很少有一个地方，能把自己的想法慢慢放下来。于是，我做了这个小小的博客：没有复杂的推荐算法，没有打扰阅读的弹窗，只有文章、分类、标签，还有愿意停下来读一读的人。</p>'
                . '<h2>先让阅读变得舒服</h2>'
                . '<p>页面的灵感来自一张简单的线框图：左侧是作者、分类、标签与日历，右侧留给文章。大面积的留白、半透明的磨砂玻璃和柔和的薄荷绿，让内容成为真正的主角。</p>'
                . '<blockquote><p>好的设计不是添加更多，而是让重要的东西安静地浮现。</p></blockquote>'
                . '<h2>接下来，慢慢写</h2>'
                . '<p>这里会记录开发中的问题、读书时的句子，以及普通日子里突然冒出来的念头。更新不必频繁，但希望每一篇都认真。</p>'
                . '<ul><li>保持简单，能用的功能就是好功能。</li><li>尊重读者，也尊重自己的表达。</li><li>每隔一段时间，回头看看走过的路。</li></ul>',
        ],
        [
            'category' => 'tech-notes',
            'title' => 'PHP 安全写作清单：从输入到输出',
            'slug' => 'post-2',
            'excerpt' => '把安全当成写作习惯，而不是上线前的临时检查。这份清单覆盖输入校验、输出转义、CSRF、会话与文件上传。',
            'tags' => ['PHP', '安全'],
            'days_ago' => 8,
            'content' => '<p>写一个能运行的博客并不难，难的是让它长期安全地运行。下面这份清单，是 Banqiao 在实现每个功能时都会对照的原则。</p>'
                . '<h2>1. 输入永远不可信</h2>'
                . '<p>所有来自 URL、表单、Cookie 和上传文件的数据，都需要先校验类型、长度和格式。数据库查询统一使用 PDO 预处理语句，并关闭模拟预处理。</p>'
                . '<pre><code class="language-php">$statement = $pdo-&gt;prepare(\'SELECT id FROM users WHERE username = :username LIMIT 1\');' . "\n"
                . '$statement-&gt;execute([\'username\' =&gt; $username]);</code></pre>'
                . '<h2>2. 输出时按上下文转义</h2>'
                . '<p>HTML 文本与属性统一使用 <code>htmlspecialchars()</code> 并指定 UTF-8。富文本先在服务端用白名单清洗，再允许输出；绝不直接相信编辑器或浏览器的过滤结果。</p>'
                . '<h2>3. 每个写操作都要有 CSRF 令牌</h2>'
                . '<p>修改文章、审核评论、保存设置、退出登录，全部使用 POST，并校验与会话绑定的随机令牌。令牌比较使用 <code>hash_equals()</code>，避免时序攻击。</p>'
                . '<h2>4. 会话与密码</h2>'
                . '<p>登录成功后立即更换会话 ID，Cookie 设置 HttpOnly 与 SameSite=Lax；密码使用 Argon2id（不可用时退回 bcrypt），并限制连续失败次数。</p>'
                . '<h2>5. 上传文件要“重新生成”</h2>'
                . '<p>图片上传只接受白名单格式，校验真实 MIME 与像素尺寸，再用 GD 重新编码为随机文件名。这样既能去掉 EXIF 等元数据，也能消除伪装成图片的脚本载荷。</p>',
        ],
        [
            'category' => 'tech-notes',
            'title' => '在 MySQL 里给内容留一条清晰的路',
            'slug' => 'post-3',
            'excerpt' => '从文章、分类、标签到评论，一张简洁的数据关系图，足以支撑一个轻量博客的全部日常。',
            'tags' => ['MySQL', 'PHP'],
            'days_ago' => 15,
            'content' => '<p>博客的数据结构不需要复杂。真正重要的是关系清楚、约束可靠，让程序在增长时仍然容易理解和维护。</p>'
                . '<h2>核心关系</h2>'
                . '<ul><li>一个用户写下多篇文章。</li><li>一篇文章属于一个分类，可以有多个标签。</li><li>一篇文章拥有多条评论，评论随文章删除而清理。</li></ul>'
                . '<p>在 Banqiao 中，文章与标签通过 <code>post_tags</code> 中间表关联；删除标签时，中间表记录由外键级联清理，而删除仍有文章的分类会被阻止，避免内容无声地失去归属。</p>'
                . '<h2>为阅读而建的索引</h2>'
                . '<p>首页、分类页和标签页最常执行的查询，都围绕“已发布文章 + 发布时间”展开，因此为状态、发布时间和分类建立了组合索引。数据量不大的时候，简单和可读比过早优化更重要。</p>'
                . '<blockquote><p>结构清晰，是给未来自己最好的注释。</p></blockquote>',
        ],
        [
            'category' => 'reading',
            'title' => '慢下来，读一本没有目的的书',
            'slug' => 'post-4',
            'excerpt' => '不带目的地阅读，反而更容易遇见真正留在心里的句子。',
            'tags' => ['阅读', '随笔'],
            'days_ago' => 24,
            'content' => '<p>有一段时间，我读书总带着任务：要读完多少页，要记住哪些观点，要在笔记里留下足够多的划线。书是读完了，心里却像完成了一项工作。</p>'
                . '<h2>把阅读还给阅读</h2>'
                . '<p>后来我开始在周末的下午随手抽一本书，不设目标，也不强迫自己写读后感。读到喜欢的句子，就抄在纸上；读累了，就合上书去泡一杯茶。</p>'
                . '<p>奇妙的是，那些没有刻意记住的段落，反而在之后的某个时刻自己回来了。它们变成了看事情的角度，也变成了写字的语气。</p>'
                . '<blockquote><p>阅读不是把知识搬进屋子，而是让光从不同的方向照进来。</p></blockquote>'
                . '<p>如果你也感到被“必须有所收获”推着走，不妨试试读一本没有目的的书。慢一点，也没关系。</p>',
        ],
    ],
    'comments' => [
        [
            'post' => 'post-2',
            'author_name' => '林间',
            'author_email' => 'linjian@example.test',
            'author_url' => 'https://example.test',
            'content' => '这份清单很实用，尤其是输出转义和 CSRF 这两点。期待看到更多关于安全实践的文章。',
            'status' => 'approved',
            'days_ago' => 7,
        ],
        [
            'post' => 'post-4',
            'author_name' => '南风',
            'author_email' => 'nanfeng@example.test',
            'author_url' => '',
            'content' => '“让光从不同的方向照进来”这句话真好看。周末也想去读一本没有目的的书。',
            'status' => 'approved',
            'days_ago' => 22,
        ],
        [
            'post' => 'post-1',
            'author_name' => '小满',
            'author_email' => 'xiaoman@example.test',
            'author_url' => '',
            'content' => '页面看起来很舒服，已经加入我的阅读列表，期待后续更新。',
            'status' => 'pending',
            'days_ago' => 1,
        ],
    ],
];
