<?php
// Place an inconsistent row in the disposable database to exercise both public and admin rendering.
if (PHP_SAPI !== 'cli' || getenv('TYPECHO_SITE_URL') !== 'http://127.0.0.1:20109') exit(1);
if (getenv('TYPECHO_DB_ADAPTER') === 'Pdo_SQLite') {
    $db = new PDO('sqlite:/app/usr/diary.db');
    $prefix = 'typecho_';
} else {
    $db = new PDO('mysql:host=127.0.0.1;dbname=diary_test;charset=utf8mb4', 'diary_test', getenv('TYPECHO_DB_PASSWORD'));
    $prefix = 'qa_';
}
$db->exec("INSERT INTO {$prefix}diary_logs (movie, watched, kind, stars, note, submission, created)
           VALUES (9876543, '2022-01-01', '首看', 0, 'orphan-fixture', '00000000000000000000000000000000', 1)");

// Keep the default article first, then fill one more than the initial list can hold.
$add = $db->prepare("INSERT INTO {$prefix}contents (title,slug,created,modified,authorId,type,status,text)
                     VALUES (?,?,?,?,1,'post','publish','fixture')");
$db->beginTransaction();
$db->exec("UPDATE {$prefix}comments SET url='https://reader.example.org/blog/', text=':&(蛆音娘_吃瓜)' WHERE coid=1");
$db->exec("UPDATE {$prefix}users SET url='' WHERE uid=1");
$pack = '/app/usr/uploads/void-emoji';
mkdir($pack . '/aru', 0755, true);
file_put_contents($pack . '/picker.json', '{"阿鲁":[[":@(高兴)","aru/E9AB98E585B4_2x.png"]]}');
imagepng(imagecreatetruecolor(8, 8), $pack . '/aru/E9AB98E585B4_2x.png');
for ($i=1; $i<=101; ++$i) $add->execute(["older-$i","older-$i",1000000000+$i,1000000000+$i]);
$markdown = <<<'MD'
<!--markdown-->一段**摘要**。

## 正文

### 示例

```javascript
const count = 42;
```

提示前的正文<br>[notice] **测试提示** [/notice]<br>[notice]第二条[/notice]<br>提示后的正文

[photos]
![第一张](/usr/themes/LightDiary/tmdb.svg)

![第二张](/usr/themes/LightDiary/tmdb.svg)
[/photos]

:&(蛆音娘_吃瓜) :@(无奈)

`[notice]示例[/notice]`

```
[photos]
:@(无奈)
[/photos]
```

<details>
<summary>折叠</summary>
展开正文
</details>

## 结语
MD;
$db->prepare("UPDATE {$prefix}contents SET text = ? WHERE slug = 'older-101'")->execute([$markdown]);
$add->execute(['protected-post','protected-post',999999999,999999999]);
$db->exec("UPDATE {$prefix}contents SET password='private' WHERE slug='protected-post'");
$db->commit();
