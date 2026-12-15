<?php

namespace App\Filament\Resources\Posts\Schemas;

use App\Actions\ConvertImageToWebp;
use App\Models\Post;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class PostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Content')
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                                if ($operation === 'create' && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            }),
                        TextInput::make('slug')
                            ->required()
                            ->maxLength(255)
                            ->unique(Post::class, 'slug', ignoreRecord: true)
                            ->alphaDash(),
                        Textarea::make('excerpt')
                            ->rows(3)
                            ->columnSpanFull(),
                        RichEditor::make('body')
                            ->required()
                            ->columnSpanFull()
                            ->extraInputAttributes([
                                'x-on:keydown.enter.capture' => self::headingEnterHandler(),
                            ])
                            ->tools([
                                self::headingTool(1),
                                self::headingTool(2),
                                self::headingTool(3),
                            ])
                            ->toolbarButtons([
                                ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
                                ['h1', 'h2', 'h3'],
                                ['alignStart', 'alignCenter', 'alignEnd'],
                                ['blockquote', 'codeBlock', 'horizontalRule', 'bulletList', 'orderedList'],
                                ['table', 'attachFiles'],
                                ['undo', 'redo'],
                            ])
                            ->formatStateUsing(static fn (?string $state): ?string => filled($state) ? Post::formatBodyAsHtml($state) : $state)
                            ->fileAttachmentsDisk(fn (): string => config('blog.media_disk') ?: config('blog.cover_disk') ?: 'public')
                            ->fileAttachmentsDirectory('attachments')
                            ->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->fileAttachmentsMaxSize(10240)
                            ->saveUploadedFileAttachmentUsing(static function (ConvertImageToWebp $converter, TemporaryUploadedFile|UploadedFile $file): string {
                                $disk = config('blog.media_disk') ?: config('blog.cover_disk') ?: 'public';

                                return $converter->execute($file, disk: $disk, directory: 'attachments');
                            })
                            ->getFileAttachmentUrlUsing(static function (?string $file): ?string {
                                if (blank($file)) {
                                    return null;
                                }

                                $disk = config('blog.media_disk') ?: config('blog.cover_disk') ?: 'public';

                                return Storage::disk($disk)->url($file);
                            }),
                    ]),
                Section::make('Publishing')
                    ->columnSpan(1)
                    ->schema([
                        FileUpload::make('cover_image')
                            ->image()
                            ->disk(config('blog.media_disk') ?: config('blog.cover_disk') ?: 'public')
                            ->directory('covers')
                            ->visibility('public')
                            ->maxSize(10240)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->saveUploadedFileUsing(static function (ConvertImageToWebp $converter, TemporaryUploadedFile|UploadedFile $file): string {
                                return $converter->execute($file, config('blog.media_disk') ?: config('blog.cover_disk') ?: 'public');
                            }),
                        Select::make('tags')
                            ->relationship('tags', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->createOptionForm([
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(255),
                            ]),
                        Toggle::make('is_published')
                            ->label('Published')
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, bool $state): void {
                                if ($state && blank($get('published_at'))) {
                                    $set('published_at', now());
                                }
                            }),
                        DateTimePicker::make('published_at')
                            ->label('Publish at')
                            ->helperText('A future date keeps the post hidden until that time.')
                            ->required(fn (Get $get): bool => (bool) $get('is_published')),
                    ]),
            ])
            ->columns(3);
    }

    private static function headingTool(int $level): RichEditorTool
    {
        $handler = <<<JS
(() => {
    const editor = \$getEditor();
    if (!editor) return;

    const level = {$level};

    editor.chain().focus().command(({ tr, state, dispatch }) => {
        const { heading: headingType, paragraph: paragraphType } = state.schema.nodes;
        if (!headingType || !paragraphType) return false;

        let { from, to, empty, \$from, \$to } = tr.selection;

        if (!\$from.sameParent(\$to) && \$to.parentOffset === 0 && to > from) {
            const clampedTo = Math.min(to, \$from.end());
            if (clampedTo >= from) {
                to = clampedTo;
                \$to = tr.doc.resolve(to);
            }
        }

        if (!\$from.sameParent(\$to) || !\$from.parent.isTextblock || \$from.parent.type.name === 'codeBlock') {
            return editor.commands.toggleHeading({ level });
        }

        const blockStart = \$from.start();
        const blockEnd = \$from.end();
        let sliceFrom = from;
        let sliceTo = to;

        if (empty) {
            sliceFrom = blockStart;
            sliceTo = blockEnd;

            \$from.parent.forEach((child, offset) => {
                if (child.type.name !== 'hardBreak') return;
                const brStart = blockStart + offset;
                const brEnd = brStart + child.nodeSize;
                if (brEnd <= from && brEnd > sliceFrom) sliceFrom = brEnd;
                if (brStart >= to && brStart < sliceTo) sliceTo = brStart;
            });
        } else {
            while (sliceTo > sliceFrom) {
                const prev = tr.doc.nodeAt(sliceTo - 1);
                if (prev && prev.type.name === 'hardBreak') {
                    sliceTo -= prev.nodeSize;
                } else {
                    break;
                }
            }
            while (sliceFrom < sliceTo) {
                const curr = tr.doc.nodeAt(sliceFrom);
                if (curr && curr.type.name === 'hardBreak') {
                    sliceFrom += curr.nodeSize;
                } else {
                    break;
                }
            }
        }

        if (!dispatch) return true;

        if (sliceTo < blockEnd) {
            const afterNode = tr.doc.nodeAt(sliceTo);
            if (afterNode && afterNode.type.name === 'hardBreak') {
                tr.delete(sliceTo, sliceTo + afterNode.nodeSize);
            }
            const \$after = tr.doc.resolve(sliceTo);
            if (\$after.parentOffset < \$after.parent.content.size) {
                tr.split(sliceTo, 1, [{ type: paragraphType }]);
            }
        }

        let targetFrom = sliceFrom;
        let targetTo = sliceTo;

        if (sliceFrom > blockStart) {
            let splitPos = sliceFrom;
            const beforeNode = tr.doc.nodeAt(splitPos - 1);
            if (beforeNode && beforeNode.type.name === 'hardBreak') {
                tr.delete(splitPos - beforeNode.nodeSize, splitPos);
                splitPos -= beforeNode.nodeSize;
                targetTo -= beforeNode.nodeSize;
            }
            const \$before = tr.doc.resolve(splitPos);
            if (\$before.parentOffset > 0) {
                tr.split(splitPos, 1);
                targetFrom = splitPos + 2;
                targetTo += 2;
            } else {
                targetFrom = splitPos;
            }
        }

        const \$target = tr.doc.resolve(targetFrom);
        const isAlreadyHeading =
            \$target.parent.type === headingType &&
            \$target.parent.attrs.level === level;

        const nextType = isAlreadyHeading ? paragraphType : headingType;
        const nextAttrs = isAlreadyHeading ? null : { level };

        tr.setBlockType(targetFrom, Math.max(targetFrom, targetTo), nextType, nextAttrs);

        if (tr.selection.constructor && typeof tr.selection.constructor.create === 'function') {
            tr.setSelection(
                tr.selection.constructor.create(tr.doc, targetFrom, Math.max(targetFrom, targetTo))
            );
        }

        return true;
    }).run();
})()
JS;

        return RichEditorTool::make("h{$level}")
            ->label(__("filament-forms::components.rich_editor.tools.h{$level}"))
            ->jsHandler($handler)
            ->toggle()
            ->activeKey('heading')
            ->activeOptions(['level' => $level])
            ->icon("fi-o-h{$level}");
    }

    private static function headingEnterHandler(): string
    {
        return <<<'JS'
(() => {
    if ($event.shiftKey || $event.ctrlKey || $event.metaKey || $event.altKey || $event.isComposing) return;

    const editor = getEditor();
    if (!editor) return;

    const { heading: headingType, paragraph: paragraphType } = editor.state.schema.nodes;
    if (!headingType || !paragraphType) return;

    const { $from, $to } = editor.state.selection;
    if (!$from.sameParent($to) || $from.parent.type !== headingType) return;

    $event.preventDefault();
    $event.stopPropagation();

    editor.chain().focus().command(({ tr, dispatch }) => {
        if (!dispatch) return true;

        if (!tr.selection.empty) {
            tr.deleteSelection();
        }

        const splitPos = tr.selection.from;
        const $pos = tr.doc.resolve(splitPos);
        const atStart = $pos.parentOffset === 0;
        const atEnd = $pos.parentOffset === $pos.parent.content.size;

        if (atStart && atEnd) {
            tr.setBlockType(splitPos, splitPos, paragraphType);
            tr.setStoredMarks([]);
            tr.scrollIntoView();
            return true;
        }

        if (atStart) {
            tr.insert($pos.before(), paragraphType.create());
            tr.scrollIntoView();
            return true;
        }

        tr.split(splitPos, 1, [{ type: paragraphType }]);

        const newStart = splitPos + 2;
        const $newPos = tr.doc.resolve(newStart);
        const newEnd = $newPos.end();

        if (newEnd > newStart) {
            tr.removeMark(newStart, newEnd, null);
        }

        if (tr.selection.constructor && typeof tr.selection.constructor.create === 'function') {
            tr.setSelection(tr.selection.constructor.create(tr.doc, newStart));
        }

        tr.setStoredMarks([]);
        tr.scrollIntoView();

        return true;
    }).run();
})()
JS;
    }
}
