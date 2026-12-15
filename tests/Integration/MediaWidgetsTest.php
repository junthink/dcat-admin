<?php

namespace Dcat\Admin\Tests;

use Dcat\Admin\Grid;
use Dcat\Admin\Repositories\EloquentRepository;
use Dcat\Admin\Widgets\Audio;
use Dcat\Admin\Widgets\Image;
use Dcat\Admin\Widgets\MediaGallery;
use Dcat\Admin\Widgets\Video;
use RuntimeException;

/**
 * 统一媒体组件（Image / Video / Audio / MediaGallery）与 Grid Displayers 集成测试.
 */
class MediaWidgetsTest extends TestCase
{
    public function test_image_widget_supports_contain_cover_custom_resolver_and_auto_dimension(): void
    {
        // 默认 contain 模式支持 auto 维度并保留原生 preview-img 与懒加载
        $contain = Image::make('/avatar.png', 'https://cdn.example', 'auto', 50)->render();
        $this->assertStringContainsString('data-action="preview-img"', $contain);
        $this->assertStringContainsString('src="https://cdn.example/avatar.png"', $contain);
        $this->assertStringContainsString('max-height:50px', $contain);
        $this->assertStringNotContainsString('max-width:auto', $contain);
        $this->assertStringContainsString('loading="lazy"', $contain);

        // cover 模式定尺寸裁切，替代原 Cover 组件
        $cover = Image::make('/room.jpg', 'https://cdn.example')->cover(170)->render();
        $this->assertStringContainsString('dcat-media-thumb dcat-media-image is-borderless', $cover);
        $this->assertStringContainsString('width:170px;flex:0 0 170px;height:170px', $cover);
        $this->assertStringContainsString('data-action="preview-img"', $cover);

        // 自定义 URL 解析器（私有桶临时签名与异常处理）
        $signed = Image::make(['/id-front.jpg', '/broken.jpg'])
            ->urlResolver(function (string $path): string {
                if ($path === '/broken.jpg') {
                    throw new RuntimeException('sign failed');
                }

                return 'https://private.example'.$path.'?sig=ok';
            })
            ->fallback('<span class="text-danger">加载失败</span>')
            ->gap(8)
            ->render();

        $this->assertStringContainsString('class="dcat-media-gallery" style="gap:8px;"', $signed);
        $this->assertStringContainsString('https://private.example/id-front.jpg?sig=ok', $signed);
        $this->assertStringContainsString('<span class="text-danger">加载失败</span>', $signed);
    }

    public function test_video_widget_modal_and_inline_modes(): void
    {
        // 默认弹窗模式：有封面时输出 img 封面，无多余内联 Modal DOM
        $modalWithPoster = Video::make('/clips/demo.mp4', 'https://cdn.example')
            ->poster('/clips/cover.jpg')
            ->size(104, 120)
            ->title('Demo Video')
            ->render();

        $this->assertStringContainsString('data-dcat-video-trigger="1"', $modalWithPoster);
        $this->assertStringContainsString('data-dcat-video-src="https://cdn.example/clips/demo.mp4"', $modalWithPoster);
        $this->assertStringContainsString('data-dcat-video-poster="https://cdn.example/clips/cover.jpg"', $modalWithPoster);
        $this->assertStringContainsString('<img class="dcat-video-poster" src="https://cdn.example/clips/cover.jpg"', $modalWithPoster);
        $this->assertStringContainsString('width:104px;height:120px;flex:0 0 104px;', $modalWithPoster);
        $this->assertStringContainsString('position:relative;overflow:hidden;', $modalWithPoster);
        $this->assertStringContainsString('position:absolute;inset:0;width:100%;height:100%;object-fit:cover;', $modalWithPoster);
        $this->assertStringNotContainsString('btn-default', $modalWithPoster);
        $this->assertStringNotContainsString('class="modal', $modalWithPoster);

        // 无封面时自动降级为首帧 #t=0.1
        $modalFirstFrame = Video::make('/clips/vertical.mp4?v=1', 'https://cdn.example')->render();
        $this->assertStringContainsString('src="https://cdn.example/clips/vertical.mp4?v=1#t=0.1"', $modalFirstFrame);

        // 审核列表行内直播模式：默认关闭悬停预览，保留一键放大按钮
        $inline = Video::make('/audit/clip.mp4', 'https://cdn.example')
            ->inline(260, 190)
            ->render();

        $this->assertStringContainsString('data-dcat-video-inline="1"', $inline);
        $this->assertStringContainsString('data-dcat-hover-preview="0"', $inline);
        $this->assertStringContainsString('data-dcat-video-inline-play="1"', $inline);
        $this->assertStringContainsString('data-dcat-video-expand="1"', $inline);
        $this->assertStringContainsString('width:260px;height:190px;max-width:100%;', $inline);
    }

    public function test_audio_widget_renders_compact_player_and_formats_duration(): void
    {
        $html = Audio::make('/music/song.mp3', 'https://cdn.example')
            ->duration(125)
            ->download()
            ->width(260)
            ->render();

        $this->assertStringContainsString('data-dcat-audio-player="1"', $html);
        $this->assertStringContainsString('data-dcat-audio-src="https://cdn.example/music/song.mp3"', $html);
        $this->assertStringContainsString('data-dcat-audio-duration="02:05"', $html);
        $this->assertStringContainsString('00:00 / 02:05', $html);
        $this->assertStringContainsString('class="dcat-audio-download"', $html);
        $this->assertStringContainsString('width:260px;max-width:100%;', $html);

        $this->assertSame('-', Audio::make('')->empty('-')->render());
    }

    public function test_media_gallery_splits_images_videos_and_audio(): void
    {
        $html = MediaGallery::make('/a.jpg,/b.MP4?v=2,/c.mp3', 'https://cdn.example')
            ->square(88)
            ->gap(10)
            ->render();

        $this->assertStringContainsString('class="dcat-media-stack" style="gap:10px;"', $html);
        $this->assertStringContainsString('class="dcat-media-gallery" style="gap:10px;"', $html);
        $this->assertStringContainsString('class="dcat-media-audio-list" style="gap:10px;"', $html);
        $this->assertStringContainsString('src="https://cdn.example/a.jpg"', $html);
        $this->assertStringContainsString('data-dcat-video-src="https://cdn.example/b.MP4?v=2"', $html);
        $this->assertStringContainsString('data-dcat-audio-src="https://cdn.example/c.mp3"', $html);

        // 支持带显式 type/file 的结构化数组（兼容 Feedback 附件格式）
        $structured = MediaGallery::make([
            ['type' => 'image', 'file' => '/f1.png'],
            ['type' => 'video', 'file' => '/f2.mov', 'poster' => '/f2-cover.jpg'],
        ], 'https://cdn.example')->render();

        $this->assertStringContainsString('src="https://cdn.example/f1.png"', $structured);
        $this->assertStringContainsString('data-dcat-video-poster="https://cdn.example/f2-cover.jpg"', $structured);
    }

    public function test_grid_displayers_are_registered_and_render_with_row_context(): void
    {
        $grid = Grid::make(new class extends EloquentRepository {
            protected $eloquentClass = \Dcat\Admin\Models\Administrator::class;
        });

        $imgColumn = $grid->column('avatar')->image('https://cdn.example', fn (Image $img) => $img->cover(80));
        $videoColumn = $grid->column('video_url')->video('https://cdn.example', fn (Video $v) => $v->square(60));
        $audioColumn = $grid->column('audio_url')->audio('https://cdn.example', fn (Audio $a) => $a->duration(65));
        $galleryColumn = $grid->column('attachments')->mediaGallery('https://cdn.example');

        $this->assertSame('avatar', $imgColumn->getName());
        $this->assertSame('video_url', $videoColumn->getName());
        $this->assertSame('audio_url', $audioColumn->getName());
        $this->assertSame('attachments', $galleryColumn->getName());
    }
}
