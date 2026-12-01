import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { KpiCard } from './kpi-card'
import { StatusIndicator } from './status-indicator'

describe('status and KPI presentation', () => {
  it('always pairs status colour with a text label', () => {
    render(<StatusIndicator status="critical" />)
    expect(screen.getByText('Critical')).toBeInTheDocument()
  })

  it('renders a KPI card with target, variance and an accessible trend', () => {
    render(<KpiCard name="Average cycle time" value="12.4" unit="min" target="10.0 min" variance="+2.4 min" trend={{ direction: 'up', label: '8.2%' }} status="warning" />)
    expect(screen.getByText('Average cycle time')).toBeInTheDocument()
    expect(screen.getByText('Target: 10.0 min')).toBeInTheDocument()
    expect(screen.getByText('+2.4 min')).toBeInTheDocument()
    expect(screen.getByText(/Up/)).toHaveClass('sr-only')
    expect(screen.getByText('Warning')).toBeInTheDocument()
  })
})
