import type { JSX, Key, ReactNode } from "react";
import { useEffect, useEffectEvent, useLayoutEffect, useRef, useState } from "react";

import { InfiniteScroll, router, usePage } from "@inertiajs/react";

import { useVirtualizer, type VirtualItem } from "@tanstack/react-virtual";

interface SavedListPosition {
  measurements: VirtualItem[];
  scrollOffset: number;
}

interface VirtualInfiniteListProps<Item> {
  data: string;
  endLabel?: string;
  estimateSize: number;
  getItemKey: (item: Item) => Key;
  items: Item[];
  loadingMoreLabel: string;
  renderItem: (item: Item) => ReactNode;
  scrollElement: HTMLDivElement | null;
}

function VirtualInfiniteList<Item>(props: VirtualInfiniteListProps<Item>): JSX.Element {
  const {
    data,
    endLabel,
    estimateSize,
    getItemKey,
    items,
    loadingMoreLabel,
    renderItem,
    scrollElement,
  } = props;

  const { scrollProps } = usePage();

  const listRef = useRef<HTMLDivElement | null>(null);

  const positionKey = `${data}:list-position`;

  const [savedPosition] = useState<SavedListPosition | undefined>(() =>
    router.restore<SavedListPosition>(positionKey),
  );

  const [scrollMargin, setScrollMargin] = useState<number>(0);

  const hasNextPage = (scrollProps?.[data]?.nextPage ?? null) !== null;

  useLayoutEffect(() => {
    if (scrollElement === null || listRef.current === null) return;

    setScrollMargin(
      listRef.current.getBoundingClientRect().top -
        scrollElement.getBoundingClientRect().top +
        scrollElement.scrollTop,
    );
  }, [scrollElement]);

  const rowVirtualizer = useVirtualizer<HTMLDivElement, Element>({
    count: items.length,
    getScrollElement: () => scrollElement,
    estimateSize: () => estimateSize,
    initialMeasurementsCache: savedPosition?.measurements ?? [],
    initialOffset: savedPosition?.scrollOffset ?? 0,
    overscan: 5,
    scrollMargin,
    useFlushSync: false,
    getItemKey: (index) => {
      const item = items[index];

      return item === undefined ? index : getItemKey(item);
    },
  });

  const { isScrolling } = rowVirtualizer;

  const savePosition = useEffectEvent(() => {
    const position: SavedListPosition = {
      measurements: rowVirtualizer.takeSnapshot(),
      scrollOffset: scrollElement?.scrollTop ?? 0,
    };

    router.remember(position, positionKey);
  });

  useEffect(() => {
    if (scrollElement !== null && !isScrolling) savePosition();
  }, [isScrolling, items.length, scrollElement]);

  useEffect(
    () =>
      router.on("before", () => {
        savePosition();
      }),
    [],
  );

  return (
    <InfiniteScroll buffer={200} data={data} onlyNext preserveUrl>
      {({ loadingNext }) => (
        <>
          <div
            className="relative w-full"
            ref={listRef}
            style={{ height: `${rowVirtualizer.getTotalSize()}px` }}
          >
            {rowVirtualizer.getVirtualItems().map((virtualRow) => {
              const item = items[virtualRow.index];

              if (item === undefined) {
                return null;
              }

              return (
                <div
                  className="absolute top-0 left-0 w-full pb-3"
                  data-index={virtualRow.index}
                  key={virtualRow.key}
                  ref={rowVirtualizer.measureElement}
                  style={{ transform: `translateY(${virtualRow.start - scrollMargin}px)` }}
                >
                  {renderItem(item)}
                </div>
              );
            })}
          </div>

          {loadingNext && (
            <p
              aria-live="polite"
              className="py-4 text-center text-sm text-muted-foreground"
              role="status"
            >
              {loadingMoreLabel}
            </p>
          )}

          {endLabel !== undefined && !loadingNext && !hasNextPage && items.length > 0 && (
            <p className="py-4 text-center text-sm text-muted-foreground">{endLabel}</p>
          )}
        </>
      )}
    </InfiniteScroll>
  );
}

export default VirtualInfiniteList;
