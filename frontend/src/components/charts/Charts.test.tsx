import { fireEvent, render, screen } from '@testing-library/react'
import { CountBars, DailyTrendChart, PercentBars } from './Charts'

const daily = [
  { day: '2026-11-01', results: 4, average_percentage: 70 },
  { day: '2026-11-02', results: 9, average_percentage: 82 },
]

describe('charts', () => {
  it('shows an empty state instead of an empty trend chart', () => {
    render(<DailyTrendChart data={[]} />)
    expect(screen.getByText('Bu davrda natijalar yo‘q')).toBeInTheDocument()
  })

  it('exposes trend values to screen readers and on hover', () => {
    const { container } = render(<DailyTrendChart data={daily} />)
    expect(screen.getByRole('table')).toHaveTextContent('82%')

    const plot = container.querySelector('svg')!.parentElement!
    fireEvent.pointerMove(plot, { clientX: 0 })
    expect(screen.getByRole('status')).toHaveTextContent('Natijalar: 4')
  })

  it('sizes percentage bars by value and clamps them to 100%', () => {
    const { container } = render(<PercentBars data={[{ label: 'Matematika', value: 64 }, { label: 'Fizika', value: 140 }]} />)
    const bars = container.querySelectorAll<HTMLElement>('li div > div')
    expect(bars[0].style.width).toBe('64%')
    expect(bars[1].style.width).toBe('100%')
  })

  it('renders one count bar per category', () => {
    render(<CountBars data={[{ label: 'A', value: 3 }, { label: 'B', value: 0 }]} />)
    expect(screen.getByRole('table')).toHaveTextContent('A3')
  })
})
